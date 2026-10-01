<?php

namespace App\Support\Display;

use App\Models\Display;
use App\Models\DisplayEvent;
use App\Models\DisplayFrame;
use Illuminate\Support\Facades\Log;

/**
 * Applies a node display.ack or error to the frame that was sent, and logs it.
 */
final class DisplayFrameReceipt
{
    /**
     * @param  array<string, mixed>  $message
     */
    public function acknowledged(?Display $display, array $message): void
    {
        if (! $this->currentProtocol($message) || $display === null) {
            return;
        }

        $id = $this->frameId($message);

        if ($id === null) {
            return;
        }

        $frame = DisplayFrame::query()->where('frame_id', $id)->first();

        if ($frame !== null && (int) $frame->display_id !== (int) $display->id) {
            Log::warning('Display frame acknowledgement ignored', [
                'display_id' => $display->id,
                'identifier' => $display->identifier,
                'id' => $id,
            ]);

            return;
        }

        if ($frame !== null) {
            $frame->forceFill([
                'status' => DisplayFrame::Acknowledged,
                'acknowledged_at' => now(),
                'error_message' => null,
            ])->save();
        }

        Log::info('Display frame acknowledged', [
            'display_id' => $display->id,
            'identifier' => $display->identifier,
            'id' => $id,
        ]);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    public function rejected(?Display $display, array $message): void
    {
        if (! $this->currentProtocol($message) || $display === null) {
            return;
        }

        $text = $message['message'] ?? null;

        if (! is_string($text) || $text === '') {
            return;
        }

        $id = $this->frameId($message);
        $frame = $id === null
            ? null
            : DisplayFrame::query()->where('frame_id', $id)->first();

        if ($frame !== null && (int) $frame->display_id !== (int) $display->id) {
            Log::warning('Display frame rejection ignored', [
                'display_id' => $display->id,
                'identifier' => $display->identifier,
                'id' => $id,
                'message' => $text,
            ]);

            return;
        }

        if ($frame !== null) {
            $frame->forceFill([
                'status' => DisplayFrame::Rejected,
                'error_message' => $text,
            ])->save();
        }

        app(DisplayEventLog::class)->record((int) $display->id, DisplayEvent::Error, null, $text);

        Log::warning('Display frame rejected', [
            'display_id' => $display->id,
            'identifier' => $display->identifier,
            'id' => $id,
            'message' => $text,
        ]);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function currentProtocol(array $message): bool
    {
        return ($message['protocol_version'] ?? null) === DisplayWebSocketSession::Version;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function frameId(array $message): ?string
    {
        $id = $message['id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }
}
