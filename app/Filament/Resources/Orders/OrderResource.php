<?php

namespace App\Filament\Resources\Orders;

use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Tables\OrdersTable;
use App\Models\Order;
use App\Support\Filament\BeaconPitNavigationGroup;
use App\Support\Filament\HasSentenceCaseLabels;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Orders pushed by the senders. Read-only: they only come from the API.
 */
class OrderResource extends Resource
{
    use HasSentenceCaseLabels;

    protected static ?string $model = Order::class;

    protected static string|UnitEnum|null $navigationGroup = BeaconPitNavigationGroup::Donnees;

    protected static ?int $navigationSort = 20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    public static function getModelLabel(): string
    {
        return __('commande');
    }

    public static function getPluralModelLabel(): string
    {
        return __('commandes');
    }

    public static function getNavigationLabel(): string
    {
        return __('Commandes');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return OrdersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
        ];
    }
}
