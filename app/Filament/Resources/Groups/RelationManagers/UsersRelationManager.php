<?php

declare(strict_types=1);

namespace App\Filament\Resources\Groups\RelationManagers;

use App\Models\Group;
use Filament\Actions\AttachAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Actions\EditAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Membership management (PLAN §2): assign existing users to a group and set
 * their role. The `role` field is a pivot column (group_user.role) declared via
 * withPivot('role') on Group::users(), so Filament loads/saves it to the pivot
 * for both the attach and edit forms.
 *
 * Detach only removes the membership — it never deletes the user account, so
 * there is no DeleteAction / DeleteBulkAction here.
 */
class UsersRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    protected static ?string $title = 'Members';

    protected static string|\BackedEnum|null $icon = 'heroicon-o-user-group';

    /**
     * Managing who belongs to a group (and their role) is an elevated function,
     * so the panel only renders for global admins and curators. GroupPolicy
     * keeps editors and publishers out of the group resource altogether.
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        $user = Filament::auth()->user();

        return $user?->is_admin || $user?->isCurator();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('role')
                    ->options(Group::ROLES)
                    ->default('editor')
                    ->required(),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('username')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('email')
                    ->searchable(),
                TextColumn::make('role')
                    ->label('Role')
                    ->badge()
                    ->getStateUsing(fn (Model $record): mixed => data_get($record, 'pivot.role'))
                    ->formatStateUsing(fn (string $state): string => ucfirst($state))
                    ->color(fn (string $state): string => match ($state) {
                        'admin' => 'danger',
                        'curator' => 'warning',
                        'publisher' => 'success',
                        default => 'gray',
                    }),
                IconColumn::make('is_admin')
                    ->label('Global admin')
                    ->boolean()
                    ->toggleable(),
            ])
            ->headerActions([
                AttachAction::make()
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['name', 'username', 'email'])
                    ->schema(fn (AttachAction $action): array => [
                        $action->getRecordSelect()
                            ->label('User'),
                        Select::make('role')
                            ->options(Group::ROLES)
                            ->default('editor')
                            ->required(),
                    ]),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Change role'),
                DetachAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DetachBulkAction::make(),
                ]),
            ]);
    }
}
