<?php

namespace Tests\Feature;

use App\Models\Service;
use Database\Seeders\ServiceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithShop;
use Tests\TestCase;

/** The shop's real price list: 15 kg and 20 kg washers at three water temperatures, and the 5-minute dryer. */
class ServiceSeederTest extends TestCase
{
    use InteractsWithShop;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpShop();
        $this->seed(ServiceSeeder::class);
    }

    public function test_the_price_list_matches_the_shop(): void
    {
        $expected = [
            'wash_15_cold' => 6000, 'wash_15_warm' => 7000, 'wash_15_hot' => 8000,
            'wash_20_cold' => 8000, 'wash_20_warm' => 9000, 'wash_20_hot' => 10000,
            'dry_5min' => 1000,
        ];

        foreach ($expected as $code => $price) {
            $service = Service::where('code', $code)->first();
            $this->assertNotNull($service, "$code is missing");
            $this->assertSame(number_format($price, 2, '.', ''), (string) $service->price_khr, $code);
            $this->assertTrue($service->is_active, $code);
        }
        $this->assertSame(count($expected), Service::whereIn('code', array_keys($expected))->count());
    }

    public function test_dryer_is_charged_per_five_minutes(): void
    {
        // A 20 kg hot wash (10,000) plus 20 minutes of drying (4 x 1,000).
        $t = $this->order([['wash_20_hot', 1], ['dry_5min', 4]]);

        $this->assertSame('14000.00', (string) $t->fresh()->total_khr);
        $this->assertSame(2, $t->items()->count());
        $this->assertSame('4000.00', (string) $t->items()->where('service_name', 'Dryer - 5 minutes')->value('subtotal_khr'));
    }

    public function test_seeding_again_does_not_overwrite_a_changed_price(): void
    {
        Service::where('code', 'wash_15_cold')->update(['price_khr' => 6500]);

        $this->seed(ServiceSeeder::class);

        $this->assertSame('6500.00', (string) Service::where('code', 'wash_15_cold')->value('price_khr'));
        $this->assertSame(1, Service::where('code', 'wash_15_cold')->count());
    }
}
