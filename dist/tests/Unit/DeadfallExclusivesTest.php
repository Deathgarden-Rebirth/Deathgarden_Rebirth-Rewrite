<?php

namespace Tests\Unit;

use App\Classes\Config\SpecialUnlocksItemsConfig;
use App\Enums\Game\ItemOrigin;
use App\Models\Game\CatalogItem;
use PHPUnit\Framework\TestCase;

class DeadfallExclusivesTest extends TestCase
{
    public function test_exclusives_are_unlocked_by_the_right_games(): void
    {
        $this->assertContains('D876A8F0A94BA7649FDEC66F63537751', SpecialUnlocksItemsConfig::getFromAppId(872770)); // Sentinel
        $this->assertContains('75CB3720DA56ACDDF1A07B830D1BA9C9', SpecialUnlocksItemsConfig::getFromAppId(381210)); // Toth
        $this->assertContains('483120222CE751457931FAE6866B1049', SpecialUnlocksItemsConfig::getFromAppId(920440)); // Hearts and Minds
        $this->assertContains('C3621828A795CD0A43C1804A3A0BAE9B', SpecialUnlocksItemsConfig::LEGACY); // Groundbreaker
        $this->assertContains('6CA2318A4F1AC10A4534D0AF249276BA', SpecialUnlocksItemsConfig::LEGACY); // Rebuild weapon charm
    }

    public function test_all_ids_are_valid_and_listed_once(): void
    {
        foreach ((new \ReflectionClass(SpecialUnlocksItemsConfig::class))->getConstants() as $name => $hexIds) {
            foreach ($hexIds as $hexId)
                $this->assertMatchesRegularExpression('/^[0-9A-Fa-f]{32}$/', $hexId, $name);
            $this->assertCount(count($hexIds), array_unique(array_map('strtoupper', $hexIds)), $name);
        }
    }

    public function test_locked_and_exclusive_items_are_not_for_sale(): void
    {
        $item = fn (bool $purchasable, ?ItemOrigin $origin, ?int $price) => (new CatalogItem)->forceFill([
            'purchasable' => $purchasable,
            'meta_origin' => $origin,
            'default_cost_currency_a' => $price,
        ]);

        $this->assertTrue($item(true, ItemOrigin::None, 2600)->isForSale());
        $this->assertTrue($item(true, null, null)->isForSale());
        $this->assertTrue($item(true, ItemOrigin::Event, 3800)->isForSale());
        $this->assertFalse($item(false, ItemOrigin::None, 2600)->isForSale());
        $this->assertFalse($item(true, ItemOrigin::Deluxe, null)->isForSale());
    }
}
