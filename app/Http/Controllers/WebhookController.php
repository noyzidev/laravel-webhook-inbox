<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWebhookEvent;
use App\Models\WebhookEvent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    public function receive(Request $request, string $source): JsonResponse
    {
        $data = $request->validate([
            'id' => ['required', 'string', 'max:128'],
            'type' => ['required', 'string', 'max:128'],
            'data' => ['sometimes', 'array'],
        ]);

        try {
            $event = WebhookEvent::create([
                'source' => $source,
                'event_id' => $data['id'],
                'type' => $data['type'],
                'payload' => $data['data'] ?? [],
            ]);
        } catch (UniqueConstraintViolationException) {
            // The provider retried an event we already stored. Acknowledge it so it stops retrying,
            // and do not enqueue it again. The unique (source, event_id) key makes this race-safe.
            return response()->json(['status' => 'duplicate', 'event_id' => $data['id']]);
        }

        ProcessWebhookEvent::dispatch($event->id);

        return response()->json(['status' => 'accepted', 'event_id' => $data['id']], 202);
    }
}
