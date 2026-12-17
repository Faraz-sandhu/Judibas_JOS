<?php

namespace App\Modules\Pms\Http\Controllers;
use App\Http\Controllers\Controller;
use App\Modules\Pms\Services\PmsAccess;

use App\Modules\Pms\Models\Projects;
use App\Modules\Pms\Models\Sprint;
use App\Modules\Pms\Models\Tasks;
use App\Modules\Pms\Models\User;
use App\Modules\Pms\Models\Workflow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use App\Modules\Pms\Services\PmsGate as Gate;

class MyWorkController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('my-work-view');

        $validated = $request->validate([
            'view' => ['nullable','in:list,board'],
            'company' => ['nullable','integer','exists:pms_companies,id'],
            'project' => ['nullable', 'integer', 'exists:pms_projects,id'],
            'sprint' => ['nullable', 'integer', 'exists:pms_sprints,id'],
            'status' => ['nullable', 'in:pending,in_progress,in_review,completed'],
            'assignee' => ['nullable', 'integer', 'exists:users,id'],
            'workflow' => ['nullable', 'integer', 'exists:pms_workflows,id'],
        ]);

        $user = \App\Modules\Pms\Services\PmsAuth::user();
        $canManageTeam = \App\Modules\Pms\Services\PmsVisibility::allProjects() || \App\Modules\Pms\Services\PmsVisibility::teamTasks();
        $canQuickAssign = ($user->hasRole('admin') || $user->hasRole('project_manager') || $user->hasRole('team_leader')) && PmsAccess::allows($request,'task-assign');
        $query = Tasks::query()->with([
            'project:id,name,company_id',
            'project.company:id,name',
            'sprint:id,project_id,name,status,start_date,end_date',
            'users:id,name,profile_img',
            'timerLogs:id,task_id,user_id,start_time,end_time',
        ])->withCount(['subtasks', 'comments', 'attachments']);

        if (! $canManageTeam) {
            $query->where(fn (Builder $tasks) => $tasks
                ->whereHas('users', fn (Builder $users) => $users->where('users.id', $user->id))
                ->orWhereHas('subtasks.users', fn (Builder $users) => $users->where('users.id', $user->id)));
        }

        $accessibleProjectIds = (clone $query)->reorder()->select('pms_tasks.project_id')->distinct()->pluck('project_id');
        $query->when($validated['company']??null,fn(Builder $q,$id)=>$q->whereHas('project',fn($p)=>$p->where('company_id',$id)));
        $query
            ->when($validated['project'] ?? null, fn (Builder $q, $id) => $q->where('project_id', $id))
            ->when($validated['sprint'] ?? null, fn (Builder $q, $id) => $q->where('sprint_id', $id));
        $accessibleWorkflowIds = (clone $query)->reorder()->whereNotNull('pms_tasks.workflow_id')
            ->select('pms_tasks.workflow_id')->distinct()->pluck('workflow_id');
        $workflows = Workflow::query()->where('is_active', true)
            ->whereIn('pms_workflows.id', $accessibleWorkflowIds)
            ->with(['columns', 'department:id,dept_name'])->orderBy('name')->get();
        $selectedWorkflow = $workflows->firstWhere('id', (int) ($validated['workflow'] ?? 0)) ?? (($validated['view']??'board')==='board'?$workflows->first():null);
        if ($selectedWorkflow) {
            $query->where('workflow_id', $selectedWorkflow->id);
        }

        if ($canManageTeam && ! empty($validated['assignee'])) {
            $query->where(fn (Builder $tasks) => $tasks
                ->whereHas('users', fn (Builder $users) => $users->where('users.id', $validated['assignee']))
                ->orWhereHas('subtasks.users', fn (Builder $users) => $users->where('users.id', $validated['assignee'])));
        }

        $query
            ->when($validated['project'] ?? null, fn (Builder $q, $id) => $q->where('project_id', $id))
            ->when($validated['sprint'] ?? null, fn (Builder $q, $id) => $q->where('sprint_id', $id))
            ->when($validated['status'] ?? null, fn (Builder $q, $status) => $q->where('status', $status));

        $statusCounts = (clone $query)->reorder()->select([])->selectRaw('workflow_column_id, count(*) as aggregate')
            ->groupBy('workflow_column_id')->pluck('aggregate', 'workflow_column_id');
        $tasks = $query->orderBy('position')->orderByRaw('due_date IS NULL, due_date')->latest('id')->get();

        $projects = Projects::whereIn('id', $accessibleProjectIds)->with('company:id,name')->orderBy('name')->get(['id', 'name','company_id']);
        $sprints = Sprint::whereIn('project_id', $accessibleProjectIds)->latest('id')->get(['id', 'project_id', 'name', 'status']);
        $assignees = $canQuickAssign
            ? User::query()->where(function($q){\App\Modules\Pms\Services\PmsCompanyContext::users($q);})
                ->where('status', 1)
                ->whereDoesntHave('roles', fn (Builder $roles) => $roles->where('role_key', 'admin'))
                ->when(
                    $user->hasRole('team_leader') && ! $user->hasRole('admin') && ! $user->hasRole('project_manager'),
                    fn (Builder $users) => $users->whereHas(
                        'departments',
                        fn (Builder $departments) => $departments->whereIn('pms_departments.id', $user->departments->pluck('id'))
                    )
                )
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'profile_img'])
            : collect();

        return view('dashboard.my-work.index', compact(
            'tasks', 'projects', 'sprints', 'assignees', 'statusCounts', 'canManageTeam', 'canQuickAssign', 'workflows', 'selectedWorkflow'
        ));
    }
}
