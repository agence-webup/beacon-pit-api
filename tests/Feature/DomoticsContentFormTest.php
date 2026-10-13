<?php

namespace Tests\Feature;

use App\Filament\Resources\Contents\Pages\CreateContent;
use App\Models\AuthorizedSender;
use App\Models\ConsumptionReading;
use App\Models\DomoticsReading;
use App\Models\DomoticsSample;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DomoticsContentFormTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_preview_follows_every_domotics_setting(): void
    {
        $this->travelTo(Carbon::parse('2026-10-01 14:30:00', 'Europe/Paris'));
        $this->seedMeasures();
        $this->actingAs(User::factory()->create());

        $base = ['metrics' => ['temperature', 'humidity', 'consumption'], 'color' => '#FFFFFF'];
        $cases = [
            'instantanée' => ['period' => 'now'],
            'moyenne du jour' => ['period' => 'today', 'stat' => 'avg'],
            'minimum du jour' => ['period' => 'today', 'stat' => 'min'],
            'maximum du jour' => ['period' => 'today', 'stat' => 'max'],
            'cumul du jour' => ['period' => 'today', 'stat' => 'total'],
            'maximum du mois' => ['period' => 'month', 'stat' => 'max', 'consumption_unit' => 'kw'],
            'Fahrenheit' => ['period' => 'now', 'temperature_unit' => 'f'],
            'kilowatts' => ['period' => 'now', 'consumption_unit' => 'kw'],
            'sans unité' => ['period' => 'now', 'show_unit' => false],
        ];

        $previews = [];

        foreach ($cases as $name => $parameters) {
            $previews[$name] = $this->preview($base + $parameters);
        }

        $this->assertCount(count($cases), array_unique($previews), 'Each setting must change the preview: '.json_encode(array_map(fn (string $svg): string => substr(md5($svg), 0, 6), $previews)));
    }

    #[Test]
    public function changing_a_setting_in_the_open_form_redraws_the_preview(): void
    {
        $this->travelTo(Carbon::parse('2026-10-01 14:30:00', 'Europe/Paris'));
        $this->seedMeasures();
        $this->actingAs(User::factory()->create());

        $form = Livewire::test(CreateContent::class)
            ->fillForm(['preset' => 'domotics', 'parameters' => ['metrics' => ['temperature'], 'period' => 'now', 'color' => '#FFFFFF']]);
        $before = $this->svgOf($form->html());

        foreach (['period' => 'today', 'stat' => 'min', 'temperature_unit' => 'f', 'show_unit' => false] as $field => $value) {
            $form->set("data.parameters.{$field}", $value);
            $after = $this->svgOf($form->html());

            $this->assertNotSame($before, $after, "Changing {$field} did not redraw the preview.");
            $before = $after;
        }
    }

    private function preview(array $parameters): string
    {
        return $this->svgOf(Livewire::test(CreateContent::class)
            ->fillForm(['preset' => 'domotics', 'parameters' => $parameters])
            ->html());
    }

    private function svgOf(string $html): string
    {
        preg_match('/module-preview--divided.*?(<svg[^>]*viewBox="0 0 64 32".*?<\/svg>)/s', $html, $matches);

        $this->assertNotEmpty($matches, 'The preview is missing.');

        return $matches[1] ?? '';
    }

    private function seedMeasures(): void
    {
        $sender = AuthorizedSender::factory()->create();
        $at = fn (string $time): Carbon => Carbon::parse("2026-10-01 {$time}", 'Europe/Paris')->setTimezone(config('app.timezone'));

        foreach ([['temperature', 20], ['humidity', 45]] as [$metric, $value]) {
            DomoticsReading::query()->create(['authorized_sender_id' => $sender->id, 'location' => 'Salon', 'metric' => $metric, 'value' => $value, 'measured_at' => $at('14:25')]);
        }

        foreach ([['temperature', 18, '08:00'], ['temperature', 24, '12:00'], ['humidity', 40, '08:00'], ['humidity', 70, '12:00']] as [$metric, $value, $time]) {
            DomoticsSample::query()->create(['authorized_sender_id' => $sender->id, 'location' => 'Salon', 'metric' => $metric, 'value' => $value, 'min_value' => $value, 'max_value' => $value, 'samples_count' => 1, 'sampled_at' => $at($time)]);
        }

        foreach ([1000 => '08:00', 3000 => '12:00', 850 => '14:25'] as $watts => $time) {
            ConsumptionReading::factory()->create(['authorized_sender_id' => $sender->id, 'location' => 'Salon', 'kind' => 'electricity', 'metric' => 'instant', 'unit' => 'W', 'value' => $watts, 'measured_at' => $at($time), 'sampled_at' => $at($time)]);
        }
    }
}
