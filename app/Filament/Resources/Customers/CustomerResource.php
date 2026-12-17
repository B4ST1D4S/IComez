<?php

namespace App\Filament\Resources\Customers;

use App\Filament\Resources\Customers\Pages\ManageCustomers;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Support\Fields;
use App\Models\Customer;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Clientes (CRM básico, sección 14). Datos personales protegidos por la Ley 1581:
 * se ven con orders.view. El celular identifica al cliente y no se edita aquí.
 */
class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Ventas';

    protected static ?string $modelLabel = 'cliente';

    protected static ?string $pluralModelLabel = 'clientes';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $slug = 'clientes';

    protected static ?int $navigationSort = 2;

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'code', 'phone', 'email'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 3])->components([
            TextInput::make('name')->label('Nombre')->required()->maxLength(120),
            TextInput::make('email')->label('Correo')->email()->maxLength(160),
            TextInput::make('document_number')->label('Documento')->maxLength(20),
            Textarea::make('notes')->label('Notas')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('orders')->withSum(['orders as completed_total' => fn (Builder $q) => $q->where('status', 'completed')], 'total'))
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('code')->label('Código')->fontFamily('mono')->size('sm')->searchable(),
                TextColumn::make('name')->label('Nombre')->searchable()->weight('medium')
                    ->description(fn (Customer $record) => $record->email),
                TextColumn::make('phone')->label('Celular')->searchable()
                    ->url(fn (Customer $record) => 'https://wa.me/'.$record->phone, shouldOpenInNewTab: true),
                TextColumn::make('orders_count')->label('Pedidos')->numeric()->alignEnd()->sortable(),
                TextColumn::make('completed_total')->label('Compras completadas')->alignEnd()->formatStateUsing(fn ($state) => Fields::cop($state === null ? null : (int) $state))->placeholder('$0'),
                TextColumn::make('created_at')->label('Desde')->date('d/m/Y')->sortable(),
            ])
            ->recordActions([
                Action::make('orders')->label('Pedidos')->icon(Heroicon::OutlinedShoppingCart)->color('gray')
                    ->url(fn (Customer $record) => OrderResource::getUrl('index', ['search' => $record->phone, 'filters' => ['open' => ['isActive' => false]]])),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCustomers::route('/'),
        ];
    }
}
