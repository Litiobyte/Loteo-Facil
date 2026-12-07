<?php

namespace App\Domain\Imports\Services;

use App\Domain\Accounting\Services\HistoricalPeriodGuard;
use App\Domain\Accounting\Services\MonthlyClosingService;
use App\Domain\Charges\Enums\ChargeStatus;
use App\Domain\Collections\Enums\CollectionMethod;
use App\Domain\Collections\Services\CollectionApplicationService;
use App\Models\Collection;
use App\Models\CommunitySetting;
use App\Models\HistoricalAdjustment;
use App\Models\HistoricalExternalIdentity;
use App\Models\PartnerCharge;
use App\Models\Propietario;
use App\Models\User;
use App\Support\ChileanRut;
use Brick\Math\BigDecimal;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class FinancialCollectionImportService
{
    public function __construct(
        private readonly FinancialImportValueParser $parser,
        private readonly HistoricalPeriodGuard $guard,
        private readonly CollectionApplicationService $applications,
        private readonly MonthlyClosingService $closing,
    ) {}

    private const MODE_ALIASES = [
        'automatic' => 'automatic', 'automatica' => 'automatic', 'automatico' => 'automatic',
        'manual' => 'manual',
        'unapplied' => 'unapplied', 'sin aplicacion' => 'unapplied', 'sin aplicacion (unapplied)' => 'unapplied',
    ];

    /** Canoniza la modalidad: sin mayúsculas, sin tildes y con alias en español. */
    private function canonicalMode(mixed $value): string
    {
        $key = mb_strtolower(trim((string) ($value ?? '')));
        $key = strtr($key, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', '´' => '', '`' => '']);
        $key = (string) preg_replace('/\s+/', ' ', $key);

        return self::MODE_ALIASES[$key] ?? $key;
    }

    private const METHOD_ALIASES = [
        'efectivo' => 'efectivo', 'cash' => 'efectivo', 'contado' => 'efectivo',
        'transferencia' => 'transferencia', 'transfer' => 'transferencia', 'trans' => 'transferencia', 'transferencias' => 'transferencia',
        'cheque' => 'cheque', 'check' => 'cheque', 'chq' => 'cheque',
        'otro' => 'otro', 'other' => 'otro', 'otros' => 'otro',
    ];

    /** Canoniza el método de pago: sin mayúsculas, sin tildes y con alias comunes. */
    private function canonicalMethod(mixed $value): string
    {
        $key = mb_strtolower(trim((string) ($value ?? '')));
        $key = strtr($key, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u']);
        $key = (string) preg_replace('/\s+/', ' ', $key);

        return self::METHOD_ALIASES[$key] ?? $key;
    }

    public function normalize(array $data): array
    {
        if (! empty($data['evidence']) && $data['evidence'] !== 'documented') {
            throw new DomainException('Solo se admiten recaudaciones documentadas; los pagos sin comprobante corresponden a Etapa 6.');
        }
        if (empty($data['collection_date']) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) $data['collection_date'])) {
            throw new DomainException('Se requiere fecha real completa AAAA-MM-DD. Para aplicación sin fecha conocida use sin aplicación; este dominio también requiere fecha completa para registrar la recaudación.');
        }
        $data['propietario_id'] = isset($data['propietario_id']) && trim((string) $data['propietario_id']) !== ''
            ? (int) $data['propietario_id'] : null;
        $data['rut'] = isset($data['rut']) && trim((string) $data['rut']) !== '' ? trim((string) $data['rut']) : null;
        $data['mode'] = $this->canonicalMode($data['mode']);
        $data['collection_method'] = $this->canonicalMethod($data['collection_method']);
        Validator::make($data, [
            'source' => ['required', 'string', 'max:100'],
            'external_id' => ['required', 'string', 'max:191'],
            'mode' => ['required', Rule::in(['automatic', 'manual', 'unapplied'])],
            'propietario_id' => ['nullable', 'integer', 'exists:propietarios,id'],
            'rut' => ['nullable', 'string', 'max:20'],
            'amount' => ['required', 'string'],
            'collection_date' => ['required', 'string'],
            'collection_method' => ['required', Rule::in(array_column(CollectionMethod::cases(), 'value'))],
            'reference' => ['nullable', 'string', 'max:255'],
            'observations' => ['nullable', 'string'],
        ], [
            'mode.in' => 'La modalidad debe ser automatic (automática/automático), manual o unapplied (sin aplicación).',
            'collection_method.in' => 'El método de pago debe ser efectivo, transferencia (o transfer), cheque u otro.',
        ])->validate();
        $data = $this->resolveOwner($data);
        foreach (['source', 'external_id'] as $key) {
            $data[$key] = trim($data[$key]);
            if ($data[$key] === '') {
                throw new DomainException('La fuente y la identidad no pueden estar vacías.');
            }
        }
        $data['amount'] = $this->parser->amount($data['amount']);
        if (BigDecimal::of($data['amount'])->isLessThanOrEqualTo(0)) {
            throw new DomainException('El monto de la recaudación debe ser positivo.');
        }
        $data['collection_date'] = $this->parser->date($data['collection_date']);
        if ($data['collection_date'] > now()->toDateString()) {
            throw new DomainException('La fecha de recaudación no puede ser futura.');
        }
        $data['effective_date'] = $data['collection_date'];
        $allocations = $data['allocations'] ?? [];
        if (is_string($allocations)) {
            $allocations = trim($allocations) === '' ? [] : json_decode($allocations, true);
        }
        if (! is_array($allocations) || ! array_is_list($allocations)) {
            throw new DomainException('Las aplicaciones deben ser una lista JSON.');
        }
        if (($data['mode'] === 'manual') !== ($allocations !== [])) {
            throw new DomainException('El modo manual requiere aplicaciones; los demás modos no las admiten.');
        }
        foreach ($allocations as &$item) {
            if (! is_array($item) || empty($item['amount']) || (empty($item['charge_id']) && empty($item['charge_external_id']))) {
                throw new DomainException('Cada aplicación requiere monto e identidad externa o ID de cobro.');
            }
            $item['amount'] = $this->parser->amount((string) $item['amount']);
            if (BigDecimal::of($item['amount'])->isLessThanOrEqualTo(0)) {
                throw new DomainException('El monto de aplicación debe ser positivo.');
            }
        }
        unset($item);
        $data['allocations'] = $allocations;

        return $data;
    }

    /** Resuelve el propietario por ID o RUT: ambos opcionales, al menos uno obligatorio. */
    private function resolveOwner(array $data): array
    {
        if ($data['propietario_id'] === null && $data['rut'] === null) {
            throw new DomainException('Indique el ID del propietario o su RUT; uno de los dos es obligatorio.');
        }
        $rut = ChileanRut::normalize($data['rut']);
        if ($data['rut'] !== null && ($rut === null || ! ChileanRut::isValid($rut))) {
            throw new DomainException('El RUT indicado no es válido.');
        }
        if ($data['propietario_id'] !== null) {
            $owner = Propietario::query()->find($data['propietario_id']);
            if ($owner !== null && $rut !== null && mb_strtolower((string) $owner->rut) !== mb_strtolower((string) $rut)) {
                throw new DomainException('El RUT indicado no coincide con el propietario indicado.');
            }
        } else {
            $owner = Propietario::query()->where('rut', $rut)->first();
            if ($owner === null) {
                throw new DomainException('El RUT no corresponde a un propietario existente; importe primero los propietarios o use su ID.');
            }
            $data['propietario_id'] = $owner->id;
        }
        $data['rut'] = $rut;

        return $data;
    }

    public function create(array $data, User $actor, string $scope): Collection
    {
        abort_unless($actor->exists && $actor->hasRole('super_admin'), 403);
        if (DB::transactionLevel() === 0 || $scope !== (string) CommunitySetting::current()->id) {
            throw new DomainException('La importación requiere una transacción y la comunidad actual.');
        }
        $data = $this->normalize($data);
        $this->guard->lockAndValidate($data['collection_date']);
        $owner = Propietario::query()->lockForUpdate()->findOrFail($data['propietario_id']);
        foreach ([
            PartnerCharge::query()->where('propietario_id', $owner->id)->where('charge_type', 'opening_balance')->value('imputation_date'),
            HistoricalAdjustment::query()->where('propietario_id', $owner->id)->where('category', 'credit_opening')->value('effective_date'),
        ] as $cutoff) {
            if ($cutoff && $data['collection_date'] <= Carbon::parse($cutoff)->toDateString()) {
                throw new DomainException('La recaudación debe ser posterior al corte inclusivo de apertura.');
            }
        }
        $identity = ['community_scope' => $scope, 'source' => $data['source'], 'movement_type' => 'collection', 'external_id' => $data['external_id']];
        if (HistoricalExternalIdentity::query()->where($identity)->lockForUpdate()->exists()) {
            throw new DomainException('La identidad externa ya existe; requiere revisión manual.');
        }
        $manual = [];
        foreach ($data['allocations'] as $item) {
            $byId = ! empty($item['charge_id']) ? PartnerCharge::query()->find($item['charge_id']) : null;
            $byExternal = null;
            if (! empty($item['charge_external_id'])) {
                $external = HistoricalExternalIdentity::query()->where([
                    'community_scope' => $scope, 'source' => ($item['charge_source'] ?? null) ?: $data['source'],
                    'movement_type' => 'expense_charge', 'external_id' => $item['charge_external_id'],
                ])->first();
                if ($external && $external->identifiable_type === (new PartnerCharge)->getMorphClass()) {
                    $byExternal = PartnerCharge::query()->find($external->identifiable_id);
                }
            }
            if ((! empty($item['charge_id']) && ! $byId) || (! empty($item['charge_external_id']) && ! $byExternal) || ($byId && $byExternal && $byId->id !== $byExternal->id)) {
                throw new DomainException('La referencia de cobro no existe o es inconsistente.');
            }
            $charge = $byId ?? $byExternal;
            $manual[] = ['charge_id' => $charge->id, 'amount' => $item['amount']];
        }
        $payment = Collection::query()->create([
            'propietario_id' => $owner->id, 'amount' => $data['amount'], 'collection_date' => $data['collection_date'],
            'collection_method' => $data['collection_method'], 'reference' => $data['reference'] ?? null,
            'notes' => json_encode(['observations' => $data['observations'] ?? null, 'import_mode' => $data['mode'], 'import_allocations' => $data['allocations']], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_by' => $actor->id,
        ]);
        if ($data['mode'] !== 'unapplied') {
            $charges = $data['mode'] === 'automatic'
                ? $this->applications->getAvailableCharges($payment)
                : PartnerCharge::query()->whereIn('id', array_column($manual, 'charge_id'))->get();
            if ($data['mode'] === 'automatic' && $charges->isEmpty()) {
                throw new DomainException('No hay cobros pendientes; use el modo sin aplicación.');
            }
            foreach ($charges as $charge) {
                $this->guard->lockAndValidate($this->closing->chargeImputationDate($charge));
                $this->validateChargeApplications($charge);
            }
            $date = Carbon::parse($data['collection_date']);
            if ($data['mode'] === 'automatic') {
                $this->applications->applyCollectionAutomatically($payment, $date, $actor->id);
            } else {
                $this->applications->applyCollectionManually($payment, $manual, $date, $actor->id);
            }
        }
        HistoricalExternalIdentity::query()->create($identity + [
            'identifiable_type' => $payment->getMorphClass(), 'identifiable_id' => $payment->id,
        ]);

        return $payment;
    }

    private function validateChargeApplications(PartnerCharge $charge): void
    {
        $cash = DB::table('collection_allocations')->join('collections', 'collections.id', '=', 'collection_allocations.collection_id')
            ->where('collection_allocations.partner_charge_id', $charge->id)->where('collections.status', '!=', 'cancelled')
            ->pluck('collection_allocations.amount');
        $adjustments = DB::table('historical_adjustment_allocations')->where('partner_charge_id', $charge->id)->pluck('amount');
        $applied = $cash->concat($adjustments)->reduce(
            fn (BigDecimal $total, $amount): BigDecimal => $total->plus((string) $amount),
            BigDecimal::zero(),
        );
        $remaining = BigDecimal::of($charge->amount)->minus($applied);
        if ($remaining->isLessThan(0)) {
            throw new DomainException('Las aplicaciones efectivas exceden el monto del cobro.');
        }
        $status = $remaining->isZero() ? ChargeStatus::Paid : ($applied->isZero() ? ChargeStatus::Pending : ChargeStatus::Partial);
        if (! in_array($charge->status, [ChargeStatus::Cancelled, ChargeStatus::Consolidated], true)
            && ($charge->status !== $status || ! BigDecimal::of($charge->paid_amount)->isEqualTo($applied))) {
            throw new DomainException('El estado del cobro no coincide con sus aplicaciones efectivas; requiere revisión.');
        }
    }

    public function validateExisting(HistoricalExternalIdentity $identity, array $data): void
    {
        $payment = $identity->identifiable_type === (new Collection)->getMorphClass()
            ? Collection::query()->lockForUpdate()->find($identity->identifiable_id) : null;
        $notes = $payment ? json_decode((string) $payment->notes, true) : null;
        if (! $payment || ! is_array($notes)
            || (int) $payment->propietario_id !== (int) $data['propietario_id']
            || $payment->amount !== $data['amount']
            || $payment->collection_date->toDateString() !== $data['collection_date']
            || $payment->collection_method->value !== $data['collection_method']
            || $payment->reference !== ($data['reference'] ?? null)
            || ($notes['observations'] ?? null) !== ($data['observations'] ?? null)
            || ($notes['import_mode'] ?? null) !== $data['mode']
            || ($notes['import_allocations'] ?? null) !== $data['allocations']) {
            throw new DomainException('La identidad externa corresponde a contenido distinto o vínculo inválido; requiere revisión manual.');
        }
    }
}
