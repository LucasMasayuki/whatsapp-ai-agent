<?php

namespace Tests\Feature\Agent;

use App\Agent\Tools\CheckDeliveryFee;
use App\Agent\Tools\CheckOpeningHours;
use App\Agent\Tools\GetMenu;
use App\Agent\Tools\LookUpOrder;
use App\Models\MenuItem;
use App\Models\Order;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoPizzeriaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsConversations;
use Tests\TestCase;

class ToolsTest extends TestCase
{
    use BuildsConversations;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoPizzeriaSeeder::class);
    }

    public function test_menu_lists_only_available_items_of_the_category(): void
    {
        MenuItem::where('name', 'Portuguesa')->update(['available' => false]);

        $result = (new GetMenu)->run(['category' => 'pizza'], $this->conversation());
        $names = array_column($result['items'], 'name');

        $this->assertNotContains('Portuguesa', $names);
        $this->assertNotContains('Refrigerante lata', $names);
        $this->assertContains('Margherita', $names);
        $this->assertSame('R$ 62,00', $result['items'][0]['price']);
    }

    public function test_delivery_fee_matches_neighborhood_ignoring_case_and_accents(): void
    {
        $result = (new CheckDeliveryFee)->run(['neighborhood' => '  BUTANTA '], $this->conversation());

        $this->assertTrue($result['delivers']);
        $this->assertSame('Butantã', $result['neighborhood']);
        $this->assertSame('R$ 10,00', $result['fee']);
        $this->assertSame(50, $result['eta_minutes']);
    }

    public function test_delivery_fee_lists_served_neighborhoods_when_not_served(): void
    {
        $result = (new CheckDeliveryFee)->run(['neighborhood' => 'Itaquera'], $this->conversation());

        $this->assertFalse($result['delivers']);
        $this->assertContains('Pinheiros', $result['served_neighborhoods']);
    }

    public function test_order_lookup_returns_the_latest_order_of_this_number(): void
    {
        $this->order('FD-1000', '5511999990000', placedMinutesAgo: 120, status: 'delivered');
        $this->order('FD-1001', '5511999990000', placedMinutesAgo: 10);

        $result = (new LookUpOrder)->run([], $this->conversation());

        $this->assertSame('FD-1001', $result['code']);
        $this->assertSame('Em preparo', $result['status']);
        $this->assertNotNull($result['eta']);
    }

    public function test_order_lookup_never_shows_another_customers_order(): void
    {
        $this->order('FD-2000', '5521888880000');

        $result = (new LookUpOrder)->run(['order_code' => 'FD-2000'], $this->conversation('5511999990000'));

        $this->assertFalse($result['found']);
        $this->assertArrayNotHasKey('items', $result);
    }

    public function test_opening_hours_open_and_closed(): void
    {
        $tool = new CheckOpeningHours;
        $conversation = $this->conversation();

        // Saturday 20:00 in São Paulo: open.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-05 20:00', 'America/Sao_Paulo'));
        $this->assertTrue($tool->run([], $conversation)['open_now']);

        // Monday: closed all day.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07 20:00', 'America/Sao_Paulo'));
        $result = $tool->run([], $conversation);
        $this->assertFalse($result['open_now']);
        $this->assertSame('fechado', $result['week']['segunda']);

        // Tuesday 15:00: before opening.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-08 15:00', 'America/Sao_Paulo'));
        $this->assertFalse($tool->run([], $conversation)['open_now']);

        CarbonImmutable::setTestNow();
    }

    public function test_tool_definitions_are_valid_for_strict_mode(): void
    {
        foreach ([new GetMenu, new CheckDeliveryFee, new LookUpOrder, new CheckOpeningHours] as $tool) {
            $definition = $tool->definition();
            $this->assertSame($tool->name(), $definition['name']);
            $this->assertFalse($definition['inputSchema']['additionalProperties']);
            $this->assertArrayHasKey('required', $definition['inputSchema']);
            $this->assertStringStartsWith('{', json_encode($definition['inputSchema']['properties']));
        }
    }

    private function order(string $code, string $waId, int $placedMinutesAgo = 10, string $status = 'preparing'): Order
    {
        return Order::create([
            'code' => $code, 'customer_wa_id' => $waId, 'status' => $status,
            'items' => ['1x Margherita'], 'total_cents' => 6900,
            'placed_at' => now()->subMinutes($placedMinutesAgo), 'eta_at' => now()->addMinutes(30),
        ]);
    }
}
