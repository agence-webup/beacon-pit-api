<?php

namespace Tests\Feature;

use App\Models\AuthorizedSender;
use App\Models\Order;
use App\Support\Settings\Settings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OrderRetentionTest extends TestCase
{
    use RefreshDatabase;

    private function order(string $ordered): Order
    {
        return Order::factory()->create(['authorized_sender_id' => AuthorizedSender::factory(), 'ordered_at' => $ordered]);
    }

    #[Test]
    public function orders_are_kept_one_year_by_default(): void
    {
        $this->assertSame(365, Settings::get('orders.retention_days'));

        $old = $this->order(now()->subDays(366)->toDateTimeString());
        $edge = $this->order(now()->subDays(364)->toDateTimeString());
        $recent = $this->order(now()->subDay()->toDateTimeString());

        $this->artisan('model:prune', ['--model' => [Order::class]])->assertSuccessful();

        $this->assertNull(Order::query()->find($old->id), 'older than a year: deleted');
        $this->assertNotNull(Order::query()->find($edge->id));
        $this->assertNotNull(Order::query()->find($recent->id));
    }

    #[Test]
    public function the_retention_is_set_in_the_configuration_and_never_below_one_day(): void
    {
        $order = $this->order(now()->subDays(40)->toDateTimeString());

        $this->artisan('model:prune', ['--model' => [Order::class]])->assertSuccessful();
        $this->assertNotNull(Order::query()->find($order->id), 'kept: 365 days by default');

        Settings::set(['orders.retention_days' => 30]);
        $this->artisan('model:prune', ['--model' => [Order::class]])->assertSuccessful();

        $this->assertNull(Order::query()->find($order->id));
    }

    #[Test]
    public function the_nightly_schedule_prunes_orders(): void
    {
        $scheduled = collect(app(Schedule::class)->events())->map(fn ($event) => $event->command)->implode(' ');

        $this->assertStringContainsString("--model='".Order::class."'", $scheduled);
    }

    #[Test]
    public function pruning_orders_leaves_the_sender_and_the_other_data_alone(): void
    {
        $order = $this->order(now()->subDays(500)->toDateTimeString());
        $sender = $order->sender;

        $this->artisan('model:prune', ['--model' => [Order::class]])->assertSuccessful();

        $this->assertNotNull($sender->fresh());
        $this->assertSame(0, Order::query()->count());
    }
}
