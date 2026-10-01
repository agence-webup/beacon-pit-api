<?php

namespace App\Console\Commands;

use App\Models\Content;
use App\Models\Display;
use App\Support\Display\DisplayFrameQueue;
use App\Support\Display\DisplayPayload;
use App\Support\Display\DisplayStreamManager;
use App\Support\Preview\PanelPreview;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;

#[Signature('display:send {identifier : Display identifier} {content : Content id, name, or module message} {--duration= : Seconds to show it, then go back to the previous content. Omit to keep it until replaced}')]
#[Description('Show a content on a display (protocol v1); it stays until replaced unless a duration is given')]
class SendDisplayContent extends Command
{
    private ?string $contentError = null;

    public function handle(PanelPreview $preview, DisplayStreamManager $streams, DisplayFrameQueue $queue): int
    {
        $identifier = (string) $this->argument('identifier');
        $display = Display::query()->where('identifier', $identifier)->first();

        if ($display === null) {
            $this->components->error("Display [{$identifier}] was not found.");

            return self::FAILURE;
        }

        if (! $display->enabled) {
            $this->components->error("Display [{$identifier}] is disabled.");

            return self::FAILURE;
        }

        $content = $this->findContent((string) $this->argument('content'));

        if ($content === null) {
            $this->components->error($this->contentError ?? 'Content was not found.');

            return self::FAILURE;
        }

        if (! $content->enabled) {
            $this->components->error("Content [{$content->name}] is disabled.");

            return self::FAILURE;
        }

        $duration = $this->option('duration') === null
            ? null
            : filter_var($this->option('duration'), FILTER_VALIDATE_INT);

        if ($duration === false || ($duration !== null && $duration < 1)) {
            $this->components->error('Duration must be a positive integer number of seconds.');

            return self::FAILURE;
        }

        try {
            $payload = DisplayPayload::fromContent($content, $preview->renderContent($content), $duration ?? DisplayPayload::InfiniteDuration);
        } catch (InvalidArgumentException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $queue->push($display->id, $payload);

        $streams->syncForQueuedContent($display, $content, $duration);

        $pixels = count($payload['pixels']);

        $this->components->info("Queued frame {$payload['id']} for {$display->identifier}.");
        $this->line("{$content->name}: {$pixels} pixels, ".($duration === null ? 'until replaced' : "{$duration}s").'.');

        if ($display->token_hash === null) {
            $this->components->warn('This display has no token yet. Generate one in the admin before the panel can connect.');
        }

        $this->line('display:websocket sends this frame when that panel is connected.');

        return self::SUCCESS;
    }

    private function findContent(string $reference): ?Content
    {
        if ($reference === '') {
            $this->contentError = 'Content reference is empty.';

            return null;
        }

        if (ctype_digit($reference)) {
            $content = Content::query()->find((int) $reference);

            if ($content instanceof Content) {
                return $content;
            }
        }

        $matches = Content::query()
            ->where(function ($query) use ($reference): void {
                $query->where('name', $reference)
                    ->orWhere('settings->parameters->message', $reference);
            })
            ->get();

        if ($matches->count() > 1) {
            $this->contentError = "Several contents match [{$reference}]. Pass the content id.";

            return null;
        }

        $content = $matches->first();

        if (! $content instanceof Content) {
            $this->contentError = "Content [{$reference}] was not found.";

            return null;
        }

        return $content;
    }
}
