<?php

namespace Workbench\App\Filament\Resources\Orders;

use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;
use Workbench\App\Filament\Resources\Orders\Pages\CreateOrder;
use Workbench\App\Filament\Resources\Orders\Pages\EditOrder;
use Workbench\App\Filament\Resources\Orders\Pages\ListOrders;
use Workbench\App\Models\Order;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static string|UnitEnum|null $navigationGroup = 'Shop';

    protected static ?string $recordTitleAttribute = 'customer';

    private const STATUSES = ['pending' => 'Pending', 'paid' => 'Paid', 'shipped' => 'Shipped', 'cancelled' => 'Cancelled'];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Order')->columns(2)->columnSpanFull()->schema([
                TextInput::make('customer')->required(),
                TextInput::make('product')->required(),
                Select::make('status')->options(self::STATUSES)->required(),
                TextInput::make('total')->numeric()->prefix('€')->required(),
                DatePicker::make('ordered_on')->required(),
                Toggle::make('is_gift')->inline(false),
            ]),
            Section::make('Note')->columnSpanFull()->schema([Textarea::make('note')->hiddenLabel()]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('customer')->searchable()->sortable()->weight('medium'),
                TextColumn::make('product')->searchable(),
                TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'paid' => 'success',
                    'shipped' => 'info',
                    'cancelled' => 'danger',
                    default => 'gray',
                }),
                TextColumn::make('total')->money('EUR')->sortable(),
                TextColumn::make('ordered_on')->date()->sortable(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'create' => CreateOrder::route('/create'),
            'edit' => EditOrder::route('/{record}/edit'),
        ];
    }
}
