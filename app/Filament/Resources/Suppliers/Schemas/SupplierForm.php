<?php

namespace App\Filament\Resources\Suppliers\Schemas;

use App\Domain\Codes\SupplierShortCode;
use App\Domain\Orders\SupplierConfirmations;
use App\Enums\DeliveryMode;
use App\Enums\DispatchAccessRole;
use App\Enums\PaymentMethod;
use App\Enums\PaymentTerms;
use App\Enums\SupplierStatus;
use App\Filament\Support\Fields;
use App\Models\ShippingZone;
use App\Models\Supplier;
use App\Models\SupplierContact;
use App\Models\SupplierZoneFee;
use App\Support\CurrentOrganization;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;

class SupplierForm
{
    /**
     * Una casilla por cada zona de «Zonas de envío» (D-38): las zonas no se repiten aquí, solo se
     * escribe cuánto cobra este proveedor en cada una. Vacía = usa el domicilio general.
     *
     * @return list<TextInput>
     */
    private static function zoneFeeFields(): array
    {
        $cop = fn (int $value): string => '$'.number_format($value, 0, ',', '.');

        return ShippingZone::query()->orderByDesc('is_active')->orderBy('sort_order')->orderBy('name')->get()
            ->map(fn (ShippingZone $zone) => Fields::money("zone_fee_{$zone->id}", $zone->name.($zone->is_active ? '' : ' (inactiva)'))
                ->placeholder('General')
                ->dehydrated(false)
                ->live(onBlur: true)
                ->afterStateHydrated(fn (TextInput $component, ?Supplier $record) => $component->state(
                    $record?->zoneFees->firstWhere('shipping_zone_id', $zone->id)?->fee,
                ))
                ->helperText(function (mixed $state) use ($zone, $cop): string {
                    $fee = filled($state) ? (int) preg_replace('/\D+/', '', (string) $state) : null;
                    $customer = 'El cliente paga '.$cop($zone->fee);

                    return match (true) {
                        $fee === null => $customer,
                        $fee > $zone->fee => $customer.' · pierdes '.$cop($fee - $zone->fee).' por entrega',
                        $fee < $zone->fee => $customer.' · te quedan '.$cop($zone->fee - $fee),
                        default => $customer.' · neutro',
                    };
                })
                ->saveRelationshipsUsing(function (Supplier $record, mixed $state) use ($zone): void {
                    $fee = filled($state) ? (int) preg_replace('/\D+/', '', (string) $state) : null;
                    $current = SupplierZoneFee::query()->where('supplier_id', $record->id)->where('shipping_zone_id', $zone->id)->first();

                    if ($fee === null) {
                        $current?->delete();

                        return;
                    }

                    ($current ?? new SupplierZoneFee(['supplier_id' => $record->id, 'shipping_zone_id' => $zone->id]))
                        ->fill(['fee' => $fee])->save();
                }))
            ->values()->all();
    }

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Datos del proveedor')
                    ->columns(2)
                    ->columnSpan(2)
                    ->schema([
                        TextInput::make('name')->label('Nombre comercial')->required()->maxLength(255),
                        TextInput::make('short_code')->label('Abreviatura')
                            ->placeholder('Se genera sola, ej. VTC_01')
                            ->helperText('Se ve como marca de agua en la tienda, en el pedido y en el portal del mensajero. Formato: 2 a 6 letras, guion bajo y 2 números.')
                            ->maxLength(12)
                            ->regex(SupplierShortCode::PATTERN)
                            ->validationMessages(['regex' => 'Usa letras y números, guion bajo y 2 dígitos, por ejemplo VTC_01.'])
                            ->unique(table: 'suppliers', column: 'short_code', ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->where('organization_id', app(CurrentOrganization::class)->id()))
                            ->dehydrateStateUsing(fn (?string $state) => filled($state) ? Str::upper(trim($state)) : null),
                        TextInput::make('legal_name')->label('Razón social')->maxLength(255),
                        TextInput::make('tax_id')->label('NIT')->maxLength(30),
                        TextInput::make('supplier_type')->label('Tipo de proveedor')->placeholder('Mayorista, importador, fabricante…')->maxLength(30),
                        TextInput::make('city')->label('Ciudad')->maxLength(255),
                        TextInput::make('address')->label('Dirección')->maxLength(255)->columnSpanFull(),
                    ]),

                Section::make('Estado')
                    ->columnSpan(1)
                    ->schema([
                        Select::make('status')->label('Estado')->options(SupplierStatus::class)->default(SupplierStatus::Active)->required()->native(false),
                        TextInput::make('priority')->label('Prioridad de compra')->numeric()->integer()->minValue(1)->maxValue(999)
                            ->placeholder('Sin prioridad')
                            ->helperText('Si un producto lo tienen varios proveedores, siempre se usa el más barato con existencias (mejor precio para el cliente). Si cuestan lo mismo, gana el de mejor prioridad: 1 primero. Vacío = después de los que tienen prioridad.'),
                        TextInput::make('catalog_url')->label('Catálogo en línea')->url()->maxLength(255)
                            ->helperText('Solo referencia. Leerlo automáticamente exige autorización escrita.'),
                        DateTimePicker::make('catalog_access_authorized_at')->label('Autorizó leer su catálogo el')
                            ->helperText('Guarda la evidencia de la autorización en las notas.')
                            ->native(false),
                        Select::make('stock_confirmation_mode')->label('Existencias de cada pedido: ¿se confirma solo?')->required()->native(false)->default('ask')
                            ->options(SupplierConfirmations::MODES)->live()
                            // «Sí» (se confirma solo): de entrada no se le pregunta por ningún medio; «No»: con el enlace.
                            ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                                if ($state === 'catalog' || $state === 'api') {
                                    $set('stock_question_channel', 'none');
                                } elseif ($get('stock_question_channel') === 'none') {
                                    $set('stock_question_channel', 'link');
                                }
                            })
                            ->helperText('«Sí»: para proveedores que actualizan su catálogo al instante. «No»: si lo actualizan a mano y otro puede llevarse las unidades antes. Si un producto ya no está publicado o no alcanza la cantidad, igual se le pregunta.'),
                        Select::make('stock_question_channel')->label('Cuando hay que preguntarle, ¿cómo?')->required()->native(false)->default('link')
                            ->options(SupplierConfirmations::CHANNELS)
                            ->helperText(fn (Get $get) => $get('stock_question_channel') === 'none'
                                ? 'No aplica: no se le pregunta por ningún medio. Si algo no cuadra con su catálogo, el pedido queda pendiente y lo confirmas tú con «Respuesta del proveedor».'
                                : 'En el pedido aparece el botón «Preguntar a…» que abre WhatsApp con el mensaje listo.')->live(),
                    ]),

                Section::make('Condiciones comerciales')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        Select::make('payment_terms')->label('Forma de pago')->options(PaymentTerms::class)->native(false)->live(),
                        TextInput::make('credit_days')->label('Días de crédito')->numeric()->minValue(1)->maxValue(365)
                            ->visible(fn (Get $get) => $get('payment_terms') === PaymentTerms::Credit || $get('payment_terms') === PaymentTerms::Credit->value),
                        CheckboxList::make('delivery_modes')->label('Cómo entrega')->options(DeliveryMode::class)->columns(1),
                        TextInput::make('preparation_days')->label('Días de preparación')->numeric()->minValue(0)->maxValue(90),
                        TextInput::make('dispatch_days')->label('Días de despacho')->numeric()->minValue(0)->maxValue(90),
                        Textarea::make('warranty_policy')->label('Garantía')->rows(3)->columnSpanFull(),
                        Textarea::make('return_policy')->label('Política de devoluciones')->rows(3)->columnSpanFull(),
                        Textarea::make('notes')->label('Observaciones')->rows(3)->columnSpanFull(),
                    ]),

                // El proveedor despacha él mismo según el método de pago (D-36): su guía sale sola con el pedido.
                Section::make('Despacho propio')
                    ->description('Si este proveedor entrega con su propio mensajero (por ejemplo, el contra entrega), sus pedidos generan una guía con los datos de su formulario, que le llega por correo y a su mini módulo de guías.')
                    ->columns(3)
                    ->columnSpanFull()
                    ->schema([
                        CheckboxList::make('dispatch_payment_methods')->label('Despacha él mismo cuando el pago es')
                            ->options(collect(PaymentMethod::cases())->reject(fn (PaymentMethod $method) => $method === PaymentMethod::Gateway)->mapWithKeys(fn (PaymentMethod $method) => [$method->value => $method->getLabel()])->all())
                            ->helperText('Vacío = IComez despacha todo desde Pedidos (mensajero o transportadora).')
                            ->columns(1),
                        Fields::money('dispatch_fee', 'Domicilio general')
                            ->helperText('Para las zonas que no tengan tarifa abajo. Se descuenta de lo que cobra antes de transferirle a IComez.'),
                        TextEntry::make('dispatch_link')->label('Enlace general (encargado)')
                            ->state(fn (?Supplier $record) => $record?->dispatch_token ? route('supplier.dispatches', $record->dispatch_token) : 'Se crea con su primera guía.')
                            ->copyable(fn (?Supplier $record) => filled($record?->dispatch_token))
                            ->helperText('Sin usuario ni contraseña. Si tiene usuario de proveedor, también las ve en su portal.'),
                        Fieldset::make('Domicilio por zona')
                            ->columnSpanFull()
                            ->columns(['default' => 1, 'sm' => 2, 'lg' => 4])
                            ->schema(fn () => self::zoneFeeFields()),
                    ]),

                Section::make('Contactos')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('contacts')
                            ->hiddenLabel()
                            ->relationship()
                            ->columns(3)
                            ->defaultItems(0)
                            ->addActionLabel('Agregar contacto')
                            ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                            ->schema([
                                TextInput::make('name')->label('Nombre')->required()->maxLength(255),
                                TextInput::make('position')->label('Cargo')->maxLength(255),
                                TextInput::make('email')->label('Correo')->email()->maxLength(255),
                                TextInput::make('phone')->label('Teléfono')->tel()->maxLength(20),
                                TextInput::make('whatsapp')->label('WhatsApp')->tel()->maxLength(20)->placeholder('3001234567'),
                                Toggle::make('is_primary')->label('Contacto principal')->inline(false),
                                // Acceso personal al mini módulo de guías (D-41): cada uno ve solo lo suyo.
                                Select::make('dispatch_role')->label('Acceso a guías')->placeholder('Sin acceso')
                                    ->options(DispatchAccessRole::class)->native(false)
                                    ->helperText('Encargado: todo · Pagos: lo cobrado y «Ya transferí» · Mensajero: sus entregas, sin costos.'),
                                TextEntry::make('dispatch_link')->label('Su enlace de guías')->columnSpan(2)
                                    ->state(fn (?SupplierContact $record) => $record?->dispatchLink() ?? 'Se crea al guardar con un acceso.')
                                    ->copyable(fn (?SupplierContact $record) => $record?->dispatchLink() !== null)
                                    ->helperText('Mándaselo una sola vez: todas sus guías llegan a este mismo enlace. Quitar el acceso lo desactiva.'),
                            ]),
                    ]),
            ]);
    }
}
