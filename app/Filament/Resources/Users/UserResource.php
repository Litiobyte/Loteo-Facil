<?php

namespace App\Filament\Resources\Users;

use App\Domain\Users\Services\UserRoleAssignmentService;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\Propietario;
use App\Models\User;
use App\Support\AdminTableColumns;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Exceptions\Halt;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $navigationLabel = 'Usuarios';

    protected static ?string $modelLabel = 'Usuario';

    protected static ?string $pluralModelLabel = 'Usuarios';

    public static function form(Schema $schema): Schema
    {
        $roleService = app(UserRoleAssignmentService::class);

        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nombre')
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label('Correo electrónico')
                    ->email()
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                TextInput::make('password')
                    ->label('Contrasena')
                    ->password()
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->dehydrated(fn (?string $state): bool => filled($state))
                    ->minLength(8)
                    ->maxLength(255),
                Select::make('role')
                    ->label('Rol')
                    ->required()
                    ->options(fn (): array => $roleService->roleOptionsFor(Auth::user()))
                    ->searchable()
                    ->preload(),
                Select::make('secondary_propietario_id')
                    ->label('Propietario asociado (acceso de solo lectura)')
                    ->helperText('Selecciona un propietario para dar acceso secundario de solo lectura con rol propietario. Deja vacío para no asociar o desvincular. Las cuentas principales no pueden ser secundarias.')
                    ->options(fn (): array => Propietario::query()->orderBy('nombre')->get()
                        ->mapWithKeys(fn (Propietario $owner): array => [$owner->id => $owner->nombre_completo.' ('.$owner->rut.')'])->all())
                    ->searchable()
                    ->preload()
                    ->visible(fn (?User $record): bool => $record === null || ! $record->propietario()->exists()),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns(AdminTableColumns::contentSized([
                TextColumn::make('name')
                    ->label('Nombre')
                    ->sortable()
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('email')
                    ->label('Correo electrónico')
                    ->sortable()
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('owner_access')
                    ->label('Acceso propietario')
                    ->state(fn (User $record): string => $record->propietario
                        ? $record->propietario->nombre_completo.($record->secondary_propietario_id ? ' (solo lectura)' : ' (principal)')
                        : 'Sin asociar')
                    ->toggleable()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy(
                        Propietario::query()
                            ->selectRaw("CONCAT(COALESCE(nombre, ''), ' ', COALESCE(apellido, ''))")
                            ->whereColumn('propietarios.user_id', 'users.id'),
                        $direction,
                    )),
                TextColumn::make('status')
                    ->label('Estado')
                    ->state(fn (User $record): string => $record->isBlocked() ? 'Bloqueado' : 'Activo')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Bloqueado' ? 'danger' : 'success')
                    ->toggleable()
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('blocked_at', $direction)),
                TextColumn::make('roles.name')
                    ->label('Rol')
                    ->sortable(query: function (Builder $query, string $direction): Builder {
                        $roles = $query->getModel()->roles();
                        $roleName = $roles->getRelated()->qualifyColumn('name');
                        $firstRole = $roles->getRelationExistenceQuery($roles->getRelated()->newQuery(), $query, [$roleName])
                            ->orderBy($roleName)
                            ->limit(1);

                        return $query->orderBy($firstRole, $direction);
                    })
                    ->toggleable()
                    ->badge(),
            ]))
            ->filters([
                SelectFilter::make('roles')
                    ->label('Rol')
                    ->relationship('roles', 'name')
                    ->preload(),
            ])
            ->recordActions([
                Action::make('blockUser')
                    ->label(fn (User $record): string => $record->isBlocked() ? 'Desbloquear' : 'Bloquear')
                    ->icon(fn (User $record): Heroicon => $record->isBlocked() ? Heroicon::OutlinedLockOpen : Heroicon::OutlinedLockClosed)
                    ->color(fn (User $record): string => $record->isBlocked() ? 'success' : 'danger')
                    ->requiresConfirmation()
                    ->modalDescription(fn (User $record): string => $record->isBlocked()
                        ? 'El usuario volvera a poder acceder a su panel.'
                        : 'El usuario no podra acceder a su panel ni iniciar sesion.')
                    ->visible(fn (User $record): bool => Gate::allows('block', $record))
                    ->action(function (User $record): void {
                        Gate::authorize('block', $record);

                        $record->forceFill(['blocked_at' => $record->isBlocked() ? null : now()])->save();
                    })
                    ->successNotificationTitle(fn (User $record): string => $record->isBlocked() ? 'Usuario desbloqueado' : 'Usuario bloqueado'),
                Action::make('resendInvitation')
                    ->label('Reenviar invitación')
                    ->requiresConfirmation()
                    ->visible(fn (User $record): bool => $record->must_change_password && Gate::allows('update', $record))
                    ->action(function (User $record): void {
                        Gate::authorize('update', $record);
                        if ($record->must_change_password) {
                            $record->sendWelcomeNotification();
                        }
                    })
                    ->successNotificationTitle('Invitación encolada'),
                EditAction::make()
                    ->mutateRecordDataUsing(function (array $data, User $record): array {
                        $data['role'] = $record->getRoleNames()->first();

                        return $data;
                    })
                    ->using(function (array $data, User $record): void {
                        $actor = Auth::user();
                        $roleService = app(UserRoleAssignmentService::class);
                        $role = $data['role'] ?? null;

                        if (! is_string($role)) {
                            throw ValidationException::withMessages(['role' => 'Debes seleccionar un rol valido.']);
                        }

                        DB::transaction(function () use ($data, $record, $actor, $roleService, $role): void {
                            $secondaryOwnerId = $data['secondary_propietario_id'] ?? null;
                            if (filled($secondaryOwnerId)) {
                                if ($role !== 'propietario' || $record->propietario()->exists() || ! Propietario::query()->whereKey($secondaryOwnerId)->exists()) {
                                    throw ValidationException::withMessages(['secondary_propietario_id' => 'Selecciona un propietario válido para un usuario sin cuenta principal y con rol propietario.']);
                                }
                            }

                            $record->update([
                                'name' => $data['name'],
                                'email' => $data['email'],
                            ]);

                            if (filled($data['password'] ?? null)) {
                                $record->update(['password' => $data['password']]);
                            }

                            $roleService->assignRole($actor, $record, $role);
                            $record->forceFill(['secondary_propietario_id' => $secondaryOwnerId ?: null])->save();
                        });
                    }),
                DeleteAction::make()
                    ->using(function (User $record): bool {
                        try {
                            return (bool) $record->delete();
                        } catch (QueryException $exception) {
                            Notification::make()
                                ->danger()
                                ->title('No se puede eliminar el usuario')
                                ->body('Tiene registros que lo referencian. Revise documentos, comunicaciones o importaciones asociadas antes de reintentar.')
                                ->send();

                            throw new Halt;
                        }
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['roles', 'propietario', 'secondaryPropietario']);

        $user = Auth::user();

        if ($user?->hasRole('admin')) {
            $query->whereHas('roles', function (Builder $roleQuery): void {
                $roleQuery->where('name', 'propietario');
            });
        }

        return $query;
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
        ];
    }
}
