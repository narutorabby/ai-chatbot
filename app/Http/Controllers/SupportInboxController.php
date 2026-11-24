<?php

namespace App\Http\Controllers;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class SupportInboxController extends Controller
{
    public function index(Request $request): View
    {
        $resolved = $request->query('status') === 'resolved';
        $query = DB::table('conversations')->whereNotNull('escalated_at');
        $resolved ? $query->whereNotNull('resolved_at') : $query->whereNull('resolved_at');

        return view('support.index', [
            'conversations' => $query->orderByDesc('updated_at')->orderByDesc('id')->paginate(20)->withQueryString(),
            'resolved' => $resolved,
        ]);
    }

    public function show(string $conversation): View
    {
        $case = $this->caseQuery($conversation)->first();
        abort_if($case === null, 404);

        return view('support.show', [
            'case' => $case,
            'messages' => DB::table('messages')->where('conversation_id', $case->id)->orderBy('id')
                ->paginate(50),
        ]);
    }

    public function reply(Request $request, string $conversation): RedirectResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:2000']]);

        DB::transaction(function () use ($request, $conversation, $data) {
            $case = $this->caseQuery($conversation)->lockForUpdate()->first();
            abort_if($case === null, 404);
            abort_if($case->resolved_at !== null, 409, 'This conversation is resolved.');

            DB::table('messages')->insert([
                'conversation_id' => $case->id,
                'turn_id' => Str::uuid()->toString(),
                'role' => 'support',
                'author_id' => $request->user()->id,
                'body' => $data['message'],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('conversations')->where('id', $case->id)->update(['updated_at' => now()]);
        });

        return to_route('support.show', $conversation)->with('status', 'Reply sent.');
    }

    public function resolve(string $conversation): RedirectResponse
    {
        DB::transaction(function () use ($conversation) {
            $case = $this->caseQuery($conversation)->lockForUpdate()->first();
            abort_if($case === null, 404);

            if ($case->resolved_at === null) {
                DB::table('conversations')->where('id', $case->id)->update([
                    'resolved_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        return to_route('support.show', $conversation)->with('status', 'Conversation resolved.');
    }

    private function caseQuery(string $conversation): Builder
    {
        return DB::table('conversations')->where('public_id', $conversation)->whereNotNull('escalated_at');
    }
}
