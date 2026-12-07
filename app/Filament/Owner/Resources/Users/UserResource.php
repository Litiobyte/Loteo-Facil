<?php

namespace App\Filament\Owner\Resources\Users;

use App\Filament\Owner\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-user';

    protected static ?string $navigationLabel = 'Datos del propietario';

    protected static string|UnitEnum|null $navigationGroup = 'Mis Datos';

    protected static ?int $navigationSort = 0;

    protected static ?string $modelLabel = 'Datos del propietario';

    protected static ?string $pluralModelLabel = 'Datos del propietario';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                //
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label('Nombre'),
                TextColumn::make('email')
                    ->label('Correo electrónico'),
                TextColumn::make('roles.name')
                    ->label('Rol')
                    ->badge(),
            ])
            ->filters([
                //
            ])
            ->recordActions([
            ])
            ->toolbarActions([
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with('roles')
            ->whereKey(Auth::id());
    }

    public static function getNavigationBadge(): ?string
    {
        return static::ownerProfileIncomplete() ? '!' : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return static::ownerProfileIncomplete() ? 'Completa tu información' : null;
    }

    protected static function ownerProfileIncomplete(): bool
    {
        $user = Auth::user();

        return $user !== null
            && $user->hasRole('propietario')
            && $user->propietario !== null
            && ! $user->propietario->isProfileComplete();
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
        ];
    }
}
