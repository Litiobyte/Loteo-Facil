<?php

namespace App\Domain\Imports\Services;

use App\Domain\Accounting\Services\HistoricalPeriodGuard;
use App\Domain\Expenses\Enums\ExpenseStatus;
use App\Domain\Expenses\Services\ExpenseFundingPaymentService;
use App\Models\CommunitySetting;
use App\Models\Expense;
use App\Models\ExpenseFundingPayment;
use App\Models\HistoricalExternalIdentity;
use App\Models\User;
use Brick\Math\BigDecimal;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class FinancialFundingPaymentImportService
{
    public function __construct(
        private readonly FinancialImportValueParser $parser,
        private readonly HistoricalPeriodGuard $guard,
        private readonly ExpenseFundingPaymentService $payments,
    ) {}

    public function availableExpenses(User $actor): Builder
    {
        $this->authorize($actor);

        return Expense::query()->with('category')->where('status', ExpenseStatus::Distributed->value)
            ->whereColumn('funded_amount', '<', 'amount')->orderBy('id');
    }

    public function normalize(array $data): array
    {
        Validator::make($data, [
            'source' => ['required', 'string', 'max:100'],
            'external_id' => ['required', 'string', 'max:191'],
            'expense_id' => ['required', 'integer', 'exists:expenses,id'],
            'amount' => ['required', 'string'],
            'payment_date' => ['required', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/D'],
            'reference' => ['nullable', 'string', 'max:255'],
            'observations' => ['nullable', 'string'],
        ])->validate();
        foreach (['source', 'external_id'] as $key) {
            $data[$key] = trim($data[$key]);
            if ($data[$key] === '') {
                throw new DomainException('La fuente y la identidad no pueden estar vacías.');
            }
        }
        $data['amount'] = $this->parser->amount($data['amount']);
        if (BigDecimal::of($data['amount'])->isLessThanOrEqualTo(0)) {
            throw new DomainException('El monto debe ser positivo.');
        }
        $data['payment_date'] = $this->parser->date($data['payment_date']);
        if ($data['payment_date'] > now()->toDateString()) {
            throw new DomainException('La fecha de pago no puede ser futura.');
        }
        $data['effective_date'] = $data['payment_date'];
        foreach (['reference', 'observations'] as $key) {
            $data[$key] = ($data[$key] ?? null) === '' ? null : ($data[$key] ?? null);
        }
        $expense = Expense::query()->findOrFail($data['expense_id']);
        $data['legacy_funding_date'] = BigDecimal::of($expense->funded_amount)->isGreaterThan(0)
            && ! ExpenseFundingPayment::query()->where('expense_id', $expense->id)->exists()
                ? ($expense->paid_at ?? $expense->expense_date)->toDateString()
                : null;

        return $data;
    }

    public function create(array $data, User $actor, string $scope): ExpenseFundingPayment
    {
        $this->authorize($actor);
        if (DB::transactionLevel() === 0 || $scope !== (string) CommunitySetting::current()->id) {
            throw new DomainException('La importación requiere una transacción y la comunidad actual.');
        }
        $plannedLegacyDate = $data['legacy_funding_date'] ?? null;
        $data = $this->normalize($data);
        $dates = array_unique(array_filter([$data['payment_date'], $plannedLegacyDate]));
        sort($dates);
        foreach ($dates as $date) {
            $this->guard->lockAndValidate($date);
        }
        $expense = Expense::query()->lockForUpdate()->find($data['expense_id']);
        if (! $expense || $expense->status !== ExpenseStatus::Distributed) {
            throw new DomainException('El gasto debe existir y estar distribuido.');
        }
        $payments = ExpenseFundingPayment::query()->where('expense_id', $expense->id)->lockForUpdate()->get();
        $active = $payments->where('is_void', false)->reduce(
            fn (BigDecimal $sum, ExpenseFundingPayment $payment): BigDecimal => $sum->plus($payment->amount),
            BigDecimal::zero(),
        );
        if ($payments->isEmpty() && BigDecimal::of($expense->funded_amount)->isGreaterThan(0)) {
            $legacyDate = ($expense->paid_at ?? $expense->expense_date)->toDateString();
            if ($plannedLegacyDate !== $legacyDate) {
                throw new DomainException('El financiamiento previo cambió; vuelva a previsualizar el lote.');
            }
            $active = BigDecimal::of($expense->funded_amount);
        } elseif (! $active->isEqualTo($expense->funded_amount)) {
            throw new DomainException('El saldo del gasto no coincide con sus egresos; requiere revisión.');
        }
        if ($active->plus($data['amount'])->isGreaterThan($expense->amount)) {
            throw new DomainException('El monto excede el saldo pendiente del gasto.');
        }
        $notes = json_encode(['source' => $data['source'], 'reference' => $data['reference'], 'observations' => $data['observations'], 'negative_cash_authorized' => true], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $payment = $this->payments->register($expense, (float) $data['amount'], $data['payment_date'], $notes, true);
        $payment->update(['created_by' => $actor->id, 'updated_by' => $actor->id]);

        return $payment;
    }

    public function validateExisting(HistoricalExternalIdentity $identity, array $data): void
    {
        $expense = Expense::query()->lockForUpdate()->find($data['expense_id']);
        $payment = $identity->identifiable_type === (new ExpenseFundingPayment)->getMorphClass()
            ? ExpenseFundingPayment::query()->lockForUpdate()->find($identity->identifiable_id) : null;
        $notes = $payment ? json_decode((string) $payment->notes, true) : null;
        if (! $payment || $payment->is_void || ! $expense || $expense->status === ExpenseStatus::Cancelled || ! is_array($notes)
            || (int) $payment->expense_id !== (int) $data['expense_id']
            || $payment->amount !== $data['amount']
            || $payment->payment_date->toDateString() !== $data['payment_date']
            || ($notes['source'] ?? null) !== $data['source']
            || ($notes['reference'] ?? null) !== $data['reference']
            || ($notes['observations'] ?? null) !== $data['observations']
            || ($notes['negative_cash_authorized'] ?? null) !== true) {
            throw new DomainException('La identidad externa corresponde a contenido distinto o vínculo inválido; requiere revisión manual.');
        }
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->exists && $actor->hasRole('super_admin'), 403);
    }
}
