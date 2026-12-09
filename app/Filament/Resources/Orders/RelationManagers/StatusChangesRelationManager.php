<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Enums\LogisticsStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\SupplierConfirmationStatus;
use App\Models\OrderStatusChange;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Historial de estados del pedido (solo lectura).
 */
class StatusChangesRelationManager extends RelationManager
{
    protected static string $relationship = 'statusChanges';

    protected static ?string $title = 'Historial';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user')->reorder()->latest('created_at')->latest('id'))
            ->paginated(false)
            ->columns([
                TextColumn::make('created_at')->label('Fecha')->dateTime('d/m/Y g:i a', 'America/Bogota'),
                TextColumn::make('dimension')->label('Estado')->formatStateUsing(fn (string $state) => OrderStatusChange::DIMENSIONS[$state] ?? $state),
                TextColumn::make('change')->label('Cambio')
                    ->state(fn (OrderStatusChange $record) => ($record->from_status ? self::label($record->dimension, $record->from_status).' → ' : '').self::label($record->dimension, $record->to_status)),
                TextColumn::make('user.name')->label('Usuario')->placeholder('Cliente / sistema'),
                TextColumn::make('note')->label('Nota')->placeholder('—')->wrap(),
            ]);
    }

    private static function label(string $dimension, string $value): string
    {
        $enum = match ($dimension) {
            'commercial' => OrderStatus::tryFrom($value),
            'payment' => PaymentStatus::tryFrom($value),
            'logistics' => LogisticsStatus::tryFrom($value),
            'supplier' => SupplierConfirmationStatus::tryFrom($value),
            default => null,
        };

        return $enum?->getLabel() ?? $value;
    }
}
