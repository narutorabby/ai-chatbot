<?php

namespace App\Http\Controllers;

use App\Services\KnowledgeRetriever;
use App\Services\OpenAiClient;
use Illuminate\Http\JsonResponse;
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
            'messages' => $this->messages($request->session()->get('chat.conversation_id')),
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

        if (! $ai->enabled()) {
            return response()->json(['message' => 'The assistant needs an API key for its configured provider.'], 503);
        }

        $conversationId = $request->session()->get('chat.conversation_id');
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
            return response()->json(['messages' => $this->messages($conversationId)]);
        }

        $customerMessageId = $turn['customer']->id
            ?? $this->record($conversationId, $data['turn_id'], 'customer', $data['message']);

        $previous = DB::table('messages')->where('conversation_id', $conversationId)
            ->where('id', '<', $customerMessageId)
            ->orderByDesc('id')->limit(6)->get()->reverse();
        $input = $previous->map(fn ($message) => [
            'role' => $message->role === 'customer' ? 'user' : 'assistant',
            'content' => $message->body,
        ])->values()->push(['role' => 'user', 'content' => $data['message']])->all();

        $source = $knowledge->retrieve($data['message']);

        try {
            $reply = $ai->reply($input, $source);
        } catch (RuntimeException $exception) {
            return response()->json([
                'message' => $exception->getMessage(),
                'messages' => $this->messages($conversationId),
            ], 503);
        }

        $this->record($conversationId, $data['turn_id'], 'assistant', $reply, $source);

        return response()->json(['messages' => $this->messages($conversationId)]);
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
