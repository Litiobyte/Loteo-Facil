<?php

namespace App\Filament\Owner\Resources\Users\Pages;

use App\Filament\Owner\Resources\Users\UserResource;
use App\Models\Comuna;
use App\Models\Propietario;
use App\Models\Region;
use App\Models\User;
use App\Rules\ValidChileanRut;
use App\Support\ChileanRut;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ManageUsers extends Page
{
    protected static string $resource = UserResource::class;

    protected string $view = 'filament.owner.pages.mi-perfil';

    /** @var array<string, mixed> */
    public array $data = [];

    public bool $saved = false;

    public string $activeTab = 'owner';

    /** @return array<string, string> */
    public function profileFields(): array
    {
        return [
            'nombre' => 'Nombres',
            'apellido' => 'Apellidos',
            'rut' => 'RUT',
            'profesion' => 'Profesión u ocupación',
            'nacionalidad' => 'Nacionalidad',
            'email' => 'Correo de contacto',
            'telefono' => 'Teléfono',
            'direccion' => 'Dirección',
            'region_id' => 'Región',
            'comuna_id' => 'Comuna',
        ];
    }

    public function mount(): void
    {
        abort_unless(UserResource::canViewAny(), 403);
        $owner = $this->owner();
        $this->data = $owner?->only(array_keys($this->profileFields())) ?? [];
    }

    public function getTitle(): string
    {
        return 'Datos del propietario';
    }

    public function getHeading(): string
    {
        return '';
    }

    public function updatedData(mixed $value, string $key): void
    {
        $this->saved = false;
        if ($key === 'region_id') {
            $this->data['comuna_id'] = null;
        }
    }

    public function saveProfile(): void
    {
        $owner = $this->owner();
        abort_unless($owner, 403);
        Gate::authorize('updateProfile', $owner);

        foreach (array_keys($this->profileFields()) as $field) {
            $value = $this->data[$field] ?? null;
            $value = is_string($value) ? trim($value) : $value;
            $this->data[$field] = $value === '' ? null : $value;
        }
        if (is_string($this->data['rut'])) {
            $this->data['rut'] = ChileanRut::normalize($this->data['rut']);
        }

        $validated = $this->validate([
            'data.nombre' => ['required', 'string', 'max:255'],
            'data.apellido' => ['required', 'string', 'max:255'],
            'data.rut' => ['required', 'string', 'max:20', new ValidChileanRut, Rule::unique('propietarios', 'rut')->ignore($owner)],
            'data.profesion' => ['nullable', 'string', 'max:120'],
            'data.nacionalidad' => ['nullable', 'string', 'max:120'],
            'data.email' => ['required', 'email', 'max:255', Rule::unique('propietarios', 'email')->ignore($owner)],
            'data.telefono' => ['nullable', 'string', 'regex:'.Propietario::PHONE_PATTERN],
            'data.direccion' => ['nullable', 'string', 'max:255'],
            'data.region_id' => ['nullable', 'integer', Rule::exists('regiones', 'id')],
            'data.comuna_id' => ['nullable', 'integer', Rule::exists('comunas', 'id')->where('region_id', $this->data['region_id'])],
        ], [], collect($this->profileFields())->mapWithKeys(fn (string $label, string $field): array => ["data.{$field}" => $label])->all());

        $owner->update($validated['data']);
        $this->saved = true;
        Notification::make()->success()->title('Perfil actualizado')->send();
    }

    public function changePasswordAction(): Action
    {
        return Action::make('changePassword')
            ->label('Cambiar contraseña')
            ->icon('heroicon-o-key')
            ->modalHeading('Cambiar contraseña del usuario asociado')
            ->modalDescription('Confirma con tu contraseña actual. La nueva contraseña se aplicará únicamente al usuario seleccionado.')
            ->modalSubmitActionLabel('Cambiar contraseña')
            ->authorize(function (array $arguments): bool {
                $target = User::query()->find($arguments['user'] ?? null);

                return $target !== null && Gate::allows('changeAssociatedPassword', $target);
            })
            ->schema([
                TextInput::make('current_password')
                    ->label('Tu contraseña actual')
                    ->password()
                    ->autocomplete('current-password')
                    ->required()
                    ->rules(['current_password:web'])
                    ->dehydrated(false),
                TextInput::make('password')
                    ->label('Nueva contraseña')
                    ->password()
                    ->autocomplete('new-password')
                    ->required()
                    ->rules([Password::defaults()])
                    ->same('password_confirmation'),
                TextInput::make('password_confirmation')
                    ->label('Confirmar nueva contraseña')
                    ->password()
                    ->autocomplete('new-password')
                    ->required()
                    ->dehydrated(false),
            ])
            ->action(function (array $data, array $arguments): void {
                $target = User::query()->findOrFail($arguments['user'] ?? null);
                Gate::authorize('changeAssociatedPassword', $target);

                $target->forceFill([
                    'password' => $data['password'],
                    'remember_token' => Str::random(60),
                    'must_change_password' => ! $target->is(Auth::user()),
                ])->save();

                if ($target->is(Auth::user())) {
                    Auth::user()->refresh();
                    session()->put('password_hash_'.Auth::getDefaultDriver(), $target->password);
                }

                Notification::make()->success()->title('Contraseña actualizada')->send();
            });
    }

    protected function owner(): ?Propietario
    {
        abort_unless(Auth::user()?->hasRole('propietario'), 403);

        return Auth::user()->propietario;
    }

    protected function getViewData(): array
    {
        $owner = $this->owner();
        $fields = $this->profileFields();
        $missing = array_filter($fields, fn (string $field): bool => blank($this->data[$field] ?? null), ARRAY_FILTER_USE_KEY);
        $completed = count($fields) - count($missing);

        return [
            'owner' => $owner,
            'associatedUsers' => $owner
                ? User::query()->where(fn (Builder $query): Builder => $query->whereKey($owner->user_id)->orWhere('secondary_propietario_id', $owner->id))
                    ->orderBy('name')->get()
                : collect(),
            'accountEmail' => Auth::user()->email,
            'displayName' => $owner?->nombre_completo ?: Auth::user()->name,
            'fields' => $fields,
            'missing' => $missing,
            'completed' => $completed,
            'percentage' => (int) round($completed / count($fields) * 100),
            'regions' => Region::query()->orderBy('nombre')->pluck('nombre', 'id'),
            'communes' => filled($this->data['region_id'] ?? null)
                ? Comuna::query()->where('region_id', $this->data['region_id'])->orderBy('nombre')->pluck('nombre', 'id')
                : collect(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
