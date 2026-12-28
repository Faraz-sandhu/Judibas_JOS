<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only adapter for the existing PMS invitation and acceptance flow. */
class PmsInvitationDirectory
{
    public static function rows(Request $request): Collection
    {
        if (!Schema::hasTable('pms_invitations')) {
            return collect();
        }

        $rows = DB::table('pms_invitations as i')
            ->leftJoin('users as u', 'u.id', '=', 'i.recipient_id')
            ->leftJoin('pms_roles as r', 'r.id', '=', 'i.role_id')
            ->leftJoin('pms_departments as d', 'd.id', '=', 'i.department_id')
            ->select('i.*', 'u.name as recipient_name', 'u.email as recipient_email', 'r.role_name', 'd.dept_name')
            ->orderByDesc('i.id')->limit(200)->get();

        $ids = fn (string $type) => $rows->filter(fn ($row) => class_basename($row->invitable_type) === $type)->pluck('invitable_id')->unique();
        $subtasks = DB::table('pms_subtasks')->whereIn('id', $ids('Subtasks'))->get(['id', 'title', 'task_id'])->keyBy('id');
        $tasks = DB::table('pms_tasks')->whereIn('id', $ids('Tasks')->merge($subtasks->pluck('task_id')))->get(['id', 'title', 'project_id'])->keyBy('id');
        $projects = DB::table('pms_projects')->whereIn('id', $ids('Projects')->merge($tasks->pluck('project_id')))->get(['id', 'name'])->keyBy('id');

        return $rows->map(function ($row) use ($request, $subtasks, $tasks, $projects) {
            $type = class_basename($row->invitable_type);
            $context = array_filter([$row->role_name, $row->dept_name]);
            if ($row->purpose !== 'employee_onboarding') {
                $subtask = $type === 'Subtasks' ? $subtasks->get($row->invitable_id) : null;
                $task = $type === 'Tasks' ? $tasks->get($row->invitable_id) : ($subtask ? $tasks->get($subtask->task_id) : null);
                $project = $type === 'Projects' ? $projects->get($row->invitable_id) : ($task ? $projects->get($task->project_id) : null);
                $context = array_filter([$project?->name, $task?->title, $subtask?->title]);
                if (!$context) {
                    $context = ['Original assignment is no longer available'];
                }
            }
            $pending = !$row->accepted_at && !$row->declined_at && now()->lt($row->expires_at);

            return (object) [
                'id' => $row->id, 'row_key' => 'pms-'.$row->id, 'source' => 'pms',
                'name' => $row->recipient_name ?: $row->invitee_name,
                'email' => $row->recipient_email ?: $row->invitee_email,
                'access' => ['product_slugs' => ['projects'], 'company_ids' => [], 'product_company_ids' => ['projects' => []]],
                'context' => implode(' / ', $context),
                'invitation_type' => $row->purpose === 'employee_onboarding' ? 'Employee' : $type,
                'created_at' => $row->created_at, 'expires_at' => $row->expires_at,
                'accepted_at' => $row->accepted_at, 'declined_at' => $row->declined_at, 'revoked_at' => null,
                'delivery_status' => $row->delivery_status ?: 'manual',
                'invitation_url' => $pending && $row->token ? $request->getSchemeAndHttpHost().'/pms/join/'.$row->token : null,
            ];
        });
    }
}
