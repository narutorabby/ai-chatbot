<?php

namespace App\Http\Controllers;

use App\Services\KnowledgeRetriever;
use App\Services\OpenAiClient;
use App\Services\SupportWebhook;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

final class ChatController extends Controller
{
    public function show(Request $request, OpenAiClient $ai): View
    {
        $request->session()->put('chat.initialized', true);

        return view('chat', ['initial' => [
            ...$this->chatState($request->session()->get('chat.conversation_id')),
            'enabled' => $ai->enabled(),
        ]]);
    }

    public function send(Request $request, OpenAiClient $ai, KnowledgeRetriever $knowledge): JsonResponse
    {
        abort_unless($request->session()->get('chat.initialized'), 403);

        $data = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'turn_id' => ['required', 'uuid'],
        ]);

        $conversationId = $request->session()->get('chat.conversation_id');
        $handedOff = $conversationId !== null && $this->needsHuman($conversationId);
        if (! $ai->enabled() && ! $handedOff) {
            return response()->json(['message' => 'The assistant needs an API key for its configured provider.'], 503);
        }

        if ($conversationId === null) {
            $conversationId = DB::table('conversations')->insertGetId([
                'public_id' => Str::uuid()->toString(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $request->session()->put('chat.conversation_id', $conversationId);
        }

        $turn = DB::table('messages')
            ->where('conversation_id', $conversationId)
            ->where('turn_id', $data['turn_id'])
            ->get()
            ->keyBy('role');

        if ($turn->has('customer') && $turn['customer']->body !== $data['message']) {
            return response()->json(['message' => 'This request ID belongs to a different message.'], 409);
        }

        if ($turn->has('assistant')) {
            return response()->json($this->chatState($conversationId));
        }

        if ($handedOff) {
            return DB::transaction(function () use ($conversationId, $turn, $data) {
                $conversation = DB::table('conversations')->where('id', $conversationId)->lockForUpdate()->first();
                if ($conversation->resolved_at !== null && ! $turn->has('customer')) {
                    return response()->json(['message' => 'This conversation is resolved.', ...$this->chatState($conversationId)], 409);
                }
                if (! $turn->has('customer')) {
                    $this->record($conversationId, $data['turn_id'], 'customer', $data['message']);
                }

                return response()->json($this->chatState($conversationId));
            });
        }

        $customerMessageId = $turn['customer']->id
            ?? $this->record($conversationId, $data['turn_id'], 'customer', $data['message']);

        $source = $knowledge->retrieve($data['message']);
        if ($source === null) {
            return $this->handoff($conversationId, $data['turn_id'], 'no_relevant_source');
        }

        if ($source['slug'] === 'returns-policy' && preg_match('/\brefund\w*\b/i', $data['message'])) {
            return $this->handoff($conversationId, $data['turn_id'], 'refund_terms_unavailable', $source);
        }

        $previous = DB::table('messages')->where('conversation_id', $conversationId)
            ->where('id', '<', $customerMessageId)
            ->orderByDesc('id')->limit(6)->get()->reverse();
        $input = $previous->map(fn ($message) => [
            'role' => $message->role === 'customer' ? 'user' : 'assistant',
            'content' => $message->body,
        ])->values()->push(['role' => 'user', 'content' => $data['message']])->all();

        try {
            $reply = $ai->reply($input, $source);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                ...$this->chatState($conversationId),
            ], 503);
        }

        if ($reply === OpenAiClient::NEEDS_HUMAN) {
            return $this->handoff($conversationId, $data['turn_id'], 'source_insufficient', $source);
        }

        $this->record($conversationId, $data['turn_id'], 'assistant', $reply, $source);

        return response()->json($this->chatState($conversationId));
    }

    public function startNew(Request $request): RedirectResponse
    {
        $request->session()->forget('chat.conversation_id');

        return redirect('/');
    }

    private function handoff(int $conversationId, string $turnId, string $reason, ?array $source = null): JsonResponse
    {
        DB::transaction(function () use ($conversationId, $turnId, $reason, $source) {
            $transitioned = DB::table('conversations')->where('id', $conversationId)->whereNull('escalated_at')->update([
                'escalated_at' => now(),
                'escalation_reason' => $reason,
            ]);

            if ($transitioned === 0) {
                return;
            }

            $message = $reason === 'refund_terms_unavailable'
                ? 'The returns policy explains how to request a return. Support will need to confirm whether a refund applies.'
                : 'I don’t have enough information to answer that. I’ve marked this conversation for human support.';
            $this->record($conversationId, $turnId, 'assistant', $message, $source);
            app(SupportWebhook::class)->recordEscalation($conversationId, $reason);
        });

        return response()->json($this->chatState($conversationId));
    }

    private function chatState(?int $conversationId): array
    {
        $conversation = $conversationId === null ? null : DB::table('conversations')->where('id', $conversationId)
            ->first(['escalated_at', 'resolved_at']);

        return [
            'messages' => $this->messages($conversationId),
            'needsHuman' => $conversation?->escalated_at !== null,
            'resolved' => $conversation?->resolved_at !== null,
        ];
    }

    private function needsHuman(int $conversationId): bool
    {
        return DB::table('conversations')->where('id', $conversationId)->whereNotNull('escalated_at')->exists();
    }

    private function record(int $conversationId, string $turnId, string $role, string $body, ?array $source = null): int
    {
        return DB::transaction(function () use ($conversationId, $turnId, $role, $body, $source) {
            $id = DB::table('messages')->insertGetId([
                'conversation_id' => $conversationId,
                'turn_id' => $turnId,
                'role' => $role,
                'body' => $body,
                'source' => $source === null ? null : json_encode($source, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('conversations')->where('id', $conversationId)->update(['updated_at' => now()]);

            return $id;
        });
    }

    private function messages(?int $conversationId): array
    {
        if ($conversationId === null) {
            return [];
        }

        return DB::table('messages')->where('conversation_id', $conversationId)
            ->orderByDesc('id')->limit(50)->get(['id', 'role', 'body', 'turn_id', 'source'])
            ->reverse()->values()->map(function (object $message) {
                $message->source = $message->source === null ? null : json_decode($message->source, true, flags: JSON_THROW_ON_ERROR);

                return $message;
            })->all();
    }
}
