<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\RoleTask;
use App\Models\TeamMessage;
use App\Services\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class WorkspaceController extends Controller
{
    public function __construct(public AuditService $auditService) {}

    public function storeMessage(Request $request): RedirectResponse
    {
        $validTargets = array_merge(['all'], array_map(fn (UserRole $r) => $r->value, UserRole::cases()));

        $validated = $request->validate([
            'target_role' => ['required', Rule::in($validTargets)],
            'message' => ['required', 'string', 'max:500'],
        ]);

        $msg = TeamMessage::query()->create([
            'sender_id' => $request->user()->id,
            'target_role' => $validated['target_role'],
            'message' => $validated['message'],
        ]);

        $this->auditService->record(
            'send_team_message',
            TeamMessage::class,
            $msg->id,
            "Kirim pesan tim ke [{$validated['target_role']}]: ".str($validated['message'])->limit(80),
        );

        return redirect()->route('dashboard', ['chat_channel' => $validated['target_role']])->with('success', 'Pesan terkirim.');
    }

    public function storeTask(Request $request): RedirectResponse
    {
        $validTargets = array_merge(['all'], array_map(fn (UserRole $r) => $r->value, UserRole::cases()));

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'target_role' => ['nullable', Rule::in($validTargets)],
            'priority' => ['required', Rule::in(['high', 'medium', 'low'])],
        ]);

        $user = $request->user();
        $targetRole = ($user->roleEnum() === UserRole::Admin && ! empty($validated['target_role']))
            ? $validated['target_role']
            : $user->roleEnum()->value;

        RoleTask::query()->create([
            'target_role' => $targetRole,
            'title' => $validated['title'],
            'priority' => $validated['priority'],
            'due_date' => Carbon::today(),
            'created_by' => $user->id,
        ]);

        return redirect()->route('dashboard')->with('success', 'Task ditambahkan.');
    }

    public function toggleTask(Request $request, RoleTask $task): RedirectResponse
    {
        $user = $request->user();
        $role = $user->roleEnum();

        if ($role !== UserRole::Admin && ! in_array($task->target_role, [$role->value, 'all'], true)) {
            abort(403);
        }

        $completed = ! $task->is_completed;
        $task->update([
            'is_completed' => $completed,
            'completed_by' => $completed ? $user->id : null,
            'completed_at' => $completed ? Carbon::now() : null,
        ]);

        return redirect()->route('dashboard');
    }
}
