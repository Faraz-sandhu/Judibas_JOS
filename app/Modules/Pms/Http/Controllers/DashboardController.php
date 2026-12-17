<?php

namespace App\Modules\Pms\Http\Controllers;
use App\Http\Controllers\Controller;
use App\Modules\Pms\Services\PmsAccess;

use App\Modules\Pms\Models\Projects;
use App\Modules\Pms\Models\Tasks;
use App\Modules\Pms\Models\User;
use Illuminate\Http\Request;
use App\Modules\Pms\Services\PmsAuth as Auth;
use Illuminate\Support\Facades\DB;
use App\Modules\Pms\Services\PmsGate as Gate;

class DashboardController extends Controller
{
    public function deadlines(Request $request)
    {
        $validated = $request->validate(['page' => 'sometimes|integer|min:1|max:100000']);
        $page = (int) ($validated['page'] ?? 1);
        $data = $this->dashboard(20, $page)->getData(true)['data']['dashboardInsights'];
        return response()->json(['data' => $data['deadlines'], 'total' => $data['deadline_total'], 'page' => $page, 'per_page' => 20]);
    }

    public function details(Request $request)
    {
        $v = $request->validate(['metric'=>'required|string|in:totalProjects,totalTasks,openTasks,completedTasks,ongoingProjectCount,completedProjectCount,cancelledProjectCount,pendingTasksCount,inProgressTasksCount,unassignedTasksCount,adminCount,managerCount,teamLeadCount,employeeCount,teamMembersCount,teamLeadersCount','page'=>'sometimes|integer|min:1|max:100000']);
        return $this->dashboard(5, 1, $v['metric'], (int)($v['page'] ?? 1));
    }

    public function bundle()
    {
        $summary = $this->dashboard()->getData(true);
        $table = $this->index()->getData(true);
        return response()->json(['data' => $summary['data'], 'table' => $table['data']]);
    }

    public function web()
    {
        return view('welcome');
    }

    public function dashboard(int $deadlineLimit = 5, int $deadlinePage = 1, ?string $detailMetric = null, int $detailPage = 1)
    {
        Gate::authorize('dashboard-view');
        $user = Auth::user();
        $user->loadMissing('roles:id,role_key');
        $param = [];
        $projectStatusCounts = collect();
        $taskStatusCounts = null;
        switch (true) {
            case $user->hasRole('admin'):
                $roleCounts = DB::table('pms_role_users')->where(function($q){\App\Modules\Pms\Services\PmsCompanyContext::users($q,'pms_role_users.user_id');})
                    ->join('pms_roles', 'pms_roles.id', '=', 'pms_role_users.role_id')
                    ->selectRaw("COUNT(DISTINCT CASE WHEN pms_roles.role_key = 'admin' THEN pms_role_users.user_id END) as admins")
                    ->selectRaw("COUNT(DISTINCT CASE WHEN pms_roles.role_key = 'project_manager' THEN pms_role_users.user_id END) as managers")
                    ->selectRaw("COUNT(DISTINCT CASE WHEN pms_roles.role_key = 'team_leader' THEN pms_role_users.user_id END) as team_leads")
                    ->selectRaw("COUNT(DISTINCT CASE WHEN pms_roles.role_key NOT IN ('team_leader','admin','project_manager') THEN pms_role_users.user_id END) as employees")
                    ->first();
                $projectIds = Projects::where('is_general', false)->pluck('id');
                $projectStatusCounts = $this->projectStatusCounts($projectIds);
                $ongoingProjects = $this->sumStatuses($projectStatusCounts, ['pending', 'progress']);
                $completedProjects = $this->sumStatuses($projectStatusCounts, ['completed', 'delivered']);
                $cancelledProjects = $this->sumStatuses($projectStatusCounts, ['cancelled']);
                $param = [
                    'adminCount' => (int) $roleCounts->admins,
                    'managerCount' => (int) $roleCounts->managers,
                    'teamLeadCount' => (int) $roleCounts->team_leads,
                    'employeeCount' => (int) $roleCounts->employees,
                    'ongoingProjectCount' => $ongoingProjects,
                    'completedProjectCount' => $completedProjects,
                    'cancelledProjectCount' => $cancelledProjects,
                    // Temporary aliases keep cached dashboard views safe during rolling deployments.
                    'activeProjectCount' => $ongoingProjects,
                    'InActiveProjectCount' => $completedProjects + $cancelledProjects,
                ];
                $view = 'dashboard.analytics.team-reporting-dashboard';
                break;

            case $user->hasRole('project_manager'):
                $view = 'dashboard.analytics.project-manager-dashboard';
                $departmentIds = $user->departments()->pluck('pms_departments.id');
                $projectIds = Projects::where('is_general',false)->pluck('id');
                $departmentRoleCounts = $this->departmentRoleCounts($departmentIds);
                $teamMembersCount = (int) $departmentRoleCounts->team_members;
                $teamLeadersCount = (int) $departmentRoleCounts->team_leaders;
                $projectCount = $projectIds->count();
                $projectStatusCounts = $this->projectStatusCounts($projectIds);
                $ongoingProjectCount = $this->sumStatuses($projectStatusCounts, ['pending', 'progress']);
                $completedProjectCount = $this->sumStatuses($projectStatusCounts, ['completed', 'delivered']);
                $cancelledProjectCount = $this->sumStatuses($projectStatusCounts, ['cancelled']);
                $param = [
                    'teamLeadersCount' => $teamLeadersCount,
                    'teamMembersCount' => $teamMembersCount,
                    'projectCount' => $projectCount,
                    'ongoingProjectCount' => $ongoingProjectCount,
                    'completedProjectCount' => $completedProjectCount,
                    'cancelledProjectCount' => $cancelledProjectCount,
                    'activeProjectCount' => $ongoingProjectCount,
                    'inactiveProjectCount' => $completedProjectCount + $cancelledProjectCount,
                ];
                break;

            case $user->hasRole('team_leader'):
                $view = 'dashboard.analytics.teamleader-dashboard';
                $departmentIds = $user->departments()->pluck('pms_departments.id');
                $teamMembersCount = (int) $this->departmentRoleCounts($departmentIds)->team_members;
                $projectIds = Projects::where('is_general',false)->pluck('id');
                $projectCount = $projectIds->count();
                $projectStatusCounts = $this->projectStatusCounts($projectIds);
                $ongoingProjectCount = $this->sumStatuses($projectStatusCounts, ['pending', 'progress']);
                $completedProjectCount = $this->sumStatuses($projectStatusCounts, ['completed', 'delivered']);
                $cancelledProjectCount = $this->sumStatuses($projectStatusCounts, ['cancelled']);
                $taskStatusCounts = $this->taskStatusCounts(Tasks::query()->whereIn('project_id', $projectIds));
                $totalTasksCount = $taskStatusCounts->sum();
                $pendingTasksCount = (int) ($taskStatusCounts['pending'] ?? 0);
                $inProgressTasksCount = (int) ($taskStatusCounts['in_progress'] ?? 0);
                $unassignedTasksCount = Tasks::whereIn('project_id', $projectIds)
                    ->whereDoesntHave('users')
                    ->count();
                $param = [
                    'teamMembersCount' => $teamMembersCount,
                    'projectCount' => $projectCount,
                    'ongoingProjectCount' => $ongoingProjectCount,
                    'completedProjectCount' => $completedProjectCount,
                    'cancelledProjectCount' => $cancelledProjectCount,
                    'activeProjectCount' => $ongoingProjectCount,
                    'inactiveProjectCount' => $completedProjectCount + $cancelledProjectCount,
                    'totalTasksCount' => $totalTasksCount,
                    'pendingTasksCount' => $pendingTasksCount,
                    'inProgressTasksCount' => $inProgressTasksCount,
                    'unassignedTasksCount' => $unassignedTasksCount,
                ];
                break;
            default:
                $view = 'dashboard.analytics.team-member-dashboard';
                $companyView=\App\Modules\Pms\Services\PmsVisibility::allProjects()||\App\Modules\Pms\Services\PmsVisibility::teamTasks();
                $visibleProjects=$companyView?Projects::where('is_general',false)->pluck('id'):null;
                $assignedTasks=Tasks::query();
                if($companyView)$assignedTasks->whereIn('project_id',$visibleProjects);
                else $assignedTasks->where(fn($query)=>$query->whereHas('users',fn($users)=>$users->where('users.id',$user->id))->orWhereHas('subtasks.users',fn($users)=>$users->where('users.id',$user->id)));
                $assignedTaskBreakdown = (clone $assignedTasks)
                    ->select('project_id', 'status', DB::raw('COUNT(*) as total'))
                    ->groupBy('project_id', 'status')
                    ->get();
                $projectIds = $visibleProjects??$assignedTaskBreakdown->pluck('project_id')->unique()->values();
                $taskStatusCounts = $assignedTaskBreakdown->groupBy('status')
                    ->map(fn ($rows) => (int) $rows->sum('total'));
                $projectStatusCounts = $this->projectStatusCounts($projectIds);
                $ongoingProjectCount = $this->sumStatuses($projectStatusCounts, ['pending', 'progress']);
                $completedProjectCount = $this->sumStatuses($projectStatusCounts, ['completed', 'delivered']);
                $cancelledProjectCount = $this->sumStatuses($projectStatusCounts, ['cancelled']);
                $totalTasksCount = $taskStatusCounts->sum();
                $pendingTasksCount = (int) ($taskStatusCounts['pending'] ?? 0);
                $inProgressTasksCount = (int) ($taskStatusCounts['in_progress'] ?? 0);
                $completedTasksCount = (int) ($taskStatusCounts['completed'] ?? 0);
                $param = [
                    'totalTasksCount' => $totalTasksCount,
                    'pendingTasksCount' => $pendingTasksCount,
                    'inProgressTasksCount' => $inProgressTasksCount,
                    'ongoingProjectCount' => $ongoingProjectCount,
                    'completedTasksCount' => $completedTasksCount,
                    'completedProjectCount' => $completedProjectCount,
                    'cancelledProjectCount' => $cancelledProjectCount,
                    'activeProjectCount' => $ongoingProjectCount,
                    'inactiveProjectCount' => $completedProjectCount + $cancelledProjectCount,
                ];

                break;
        }

        if ($detailMetric !== null) {
            abort_unless(in_array($detailMetric, ['totalProjects','totalTasks','openTasks','completedTasks'], true) || array_key_exists($detailMetric, $param), 403);
            return $this->metricDetails($detailMetric, $detailPage, $projectIds, $user);
        }

        $chartProjectIds = $projectIds;

        $canViewTeamWorkload = $user->hasRole('admin') || $user->hasRole('project_manager') || $user->hasRole('team_leader');

        if ($taskStatusCounts === null) {
            $taskStatusCounts = $this->taskStatusCounts(Tasks::query()->whereIn('project_id', $chartProjectIds));
        }

        $param['dashboardCharts'] = [
            'projects' => [
                'labels' => ['Pending', 'In Progress', 'Completed', 'Delivered', 'Cancelled'],
                'series' => [
                    (int) ($projectStatusCounts['pending'] ?? 0),
                    (int) ($projectStatusCounts['progress'] ?? 0),
                    (int) ($projectStatusCounts['completed'] ?? 0),
                    (int) ($projectStatusCounts['delivered'] ?? 0),
                    (int) ($projectStatusCounts['cancelled'] ?? 0),
                ],
            ],
            'tasks' => [
                'labels' => ['To do', 'In Progress', 'In Review', 'Completed'],
                'series' => [
                    (int) ($taskStatusCounts['pending'] ?? 0),
                    (int) ($taskStatusCounts['in_progress'] ?? 0),
                    (int) ($taskStatusCounts['in_review'] ?? 0),
                    (int) ($taskStatusCounts['completed'] ?? 0),
                ],
            ],
        ];

        $workload = collect();
        if ($canViewTeamWorkload) {
            $workload = DB::table('pms_task_user')
                ->join('pms_tasks', 'pms_tasks.id', '=', 'pms_task_user.task_id')
                ->join('users', 'users.id', '=', 'pms_task_user.user_id')
                ->whereIn('pms_tasks.project_id', $chartProjectIds)
                ->whereIn('pms_tasks.id',Tasks::query()->select('pms_tasks.id'))
                ->whereIn('pms_tasks.status', ['pending', 'in_progress', 'in_review'])
                ->select('users.id', 'users.name', DB::raw('COUNT(DISTINCT pms_tasks.id) as task_count'))
                ->groupBy('users.id', 'users.name')
                ->orderByDesc('task_count')
                ->limit(8)
                ->get();
        }

        $deadlineQuery = Tasks::query()
            ->whereIn('project_id', $chartProjectIds)
            ->whereNotNull('due_date')
            ->whereBetween('due_date', [now()->startOfDay(), now()->addDays(7)->endOfDay()])
            ->where('status', '!=', 'completed')
            ->with(['project:id,name', 'users:id,name,profile_img'])
            ->orderBy('due_date')->orderBy('id');
        if (!\App\Modules\Pms\Services\PmsVisibility::allProjects()&&!\App\Modules\Pms\Services\PmsVisibility::teamTasks()) {
            $deadlineQuery->where(fn ($query) => $query
                ->whereHas('users', fn ($users) => $users->where('users.id', $user->id))
                ->orWhereHas('subtasks.users', fn ($users) => $users->where('users.id', $user->id)));
        }

        $deadlineTotal = (clone $deadlineQuery)->count();
        $deadlineQuery->skip(($deadlinePage - 1) * $deadlineLimit)->take($deadlineLimit);
        $param['dashboardInsights'] = [
            'deadline_total' => $deadlineTotal,
            'show_workload' => $canViewTeamWorkload,
            'workload' => [
                'labels' => $workload->pluck('name')->values(),
                'series' => $workload->pluck('task_count')->map(fn ($count) => (int) $count)->values(),
            ],
            'deadlines' => $deadlineQuery->get()->map(fn ($task) => [
                'id' => $task->id,
                'title' => $task->title,
                'project_id' => $task->project_id,
                'project' => $task->project?->name ?? 'Project',
                'due_date' => \Carbon\Carbon::parse($task->due_date)->toIso8601String(),
                'due_label' => \Carbon\Carbon::parse($task->due_date)->isToday()
                    ? 'Today'
                    : \Carbon\Carbon::parse($task->due_date)->format('M j'),
                'assignees' => $task->users->take(3)->map(fn ($assignee) => [
                    'name' => $assignee->name,
                    'avatar' => $assignee->profile_img ?: asset('assets/img/user-picture.png'),
                ])->values(),
            ])->values(),
        ];

        return view($view, $param);
    }

    private function metricDetails(string $metric, int $page, $projectIds, $user)
    {
        $people = ['adminCount','managerCount','teamLeadCount','employeeCount','teamMembersCount','teamLeadersCount'];
        if (in_array($metric, $people, true)) {
            $query = User::query()->where(function($q){\App\Modules\Pms\Services\PmsCompanyContext::users($q);});
            if (in_array($metric, ['teamMembersCount','teamLeadersCount'], true)) {
                $departments = $user->departments()->pluck('pms_departments.id');
                $query->whereHas('departments', fn($q)=>$q->whereIn('pms_departments.id', $departments));
            }
            $role = ['adminCount'=>'admin','managerCount'=>'project_manager','teamLeadCount'=>'team_leader','teamLeadersCount'=>'team_leader'][$metric] ?? null;
            $query->whereHas('roles', function($q) use($role,$metric) {
                if ($role) $q->where('role_key',$role);
                else $q->whereNotIn('role_key', $metric==='teamMembersCount'?['team_leader','project_manager']:['team_leader','admin','project_manager']);
            });
            $records = $query->with('roles:id,role_name')->orderBy('users.name')->paginate(15, ['users.id','users.name','users.designation'], 'page', $page);
            $records->getCollection()->transform(fn($person)=>['id'=>$person->id,'name'=>$person->name,'status'=>$person->roles->pluck('role_name')->implode(', '),'description'=>$person->designation,'href'=>null]);
        } elseif (in_array($metric, ['totalProjects','ongoingProjectCount','completedProjectCount','cancelledProjectCount'], true)) {
            $query = Projects::query()->whereIn('id',$projectIds);
            $statuses = ['ongoingProjectCount'=>['pending','progress'],'completedProjectCount'=>['completed','delivered'],'cancelledProjectCount'=>['cancelled']];
            if (isset($statuses[$metric])) $query->whereIn('status',$statuses[$metric]);
            $records = $query->orderBy('name')->paginate(15, ['id','name','status'], 'page', $page);
            $records->getCollection()->transform(fn($project)=>['id'=>$project->id,'name'=>$project->name,'status'=>$project->status,'description'=>'Project','href'=>$user->can('project-view')?'/pms?section=project-departments&project='.$project->id:null]);
        } else {
            $query = Tasks::query()->whereIn('project_id',$projectIds);
            if (!\App\Modules\Pms\Services\PmsVisibility::allProjects()&&!\App\Modules\Pms\Services\PmsVisibility::teamTasks()) {
                $query->where(fn($q)=>$q->whereHas('users',fn($u)=>$u->where('users.id',$user->id))->orWhereHas('subtasks.users',fn($u)=>$u->where('users.id',$user->id)));
            }
            $statuses = ['pendingTasksCount'=>['pending'],'inProgressTasksCount'=>['in_progress'],'completedTasks'=>['completed'],'openTasks'=>['pending','in_progress','in_review']];
            if (isset($statuses[$metric])) $query->whereIn('status',$statuses[$metric]);
            if ($metric==='unassignedTasksCount') $query->whereDoesntHave('users');
            $records = $query->with('project:id,name')->orderByDesc('id')->paginate(15, ['id','title','status','project_id'], 'page', $page);
            $records->getCollection()->transform(fn($task)=>['id'=>$task->id,'name'=>$task->title,'status'=>$task->status,'description'=>$task->project?->name,'href'=>$user->can('my-work-view')?'/pms?section=my-work&issue='.$task->id:($user->can('project-view')?'/pms?project='.$task->project_id.'&issue='.$task->id:null)]);
        }
        return response()->json(['data'=>$records->items(),'total'=>$records->total(),'page'=>$records->currentPage(),'last_page'=>$records->lastPage()]);
    }

    private function projectStatusCounts($projectIds)
    {
        return Projects::query()
            ->whereIn('id', $projectIds)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');
    }

    private function taskStatusCounts($query)
    {
        return $query
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');
    }

    private function sumStatuses($counts, array $statuses): int
    {
        return collect($statuses)->sum(fn ($status) => (int) ($counts[$status] ?? 0));
    }

    private function departmentRoleCounts($departmentIds)
    {
        return DB::table('pms_user_departments')
            ->join('pms_role_users', 'pms_role_users.user_id', '=', 'pms_user_departments.user_id')
            ->join('pms_roles', 'pms_roles.id', '=', 'pms_role_users.role_id')
            ->whereIn('pms_user_departments.dept_id', $departmentIds)
            ->where(function($q){\App\Modules\Pms\Services\PmsCompanyContext::users($q,'pms_user_departments.user_id');})
            ->selectRaw("COUNT(DISTINCT CASE WHEN pms_roles.role_key = 'team_leader' THEN pms_role_users.user_id END) as team_leaders")
            ->selectRaw("COUNT(DISTINCT CASE WHEN pms_roles.role_key NOT IN ('team_leader','project_manager') THEN pms_role_users.user_id END) as team_members")
            ->first();
    }

    public function index()
    {
        Gate::authorize('dashboard-view');
        $user = Auth::user();
        if ($user->hasRole('team_leader')&&!\App\Modules\Pms\Services\PmsVisibility::allProjects()) {
            $departmentIds = $user->departments()->pluck('pms_departments.id');
            $teamMembers = User::where(function($q){\App\Modules\Pms\Services\PmsCompanyContext::users($q);})->whereHas('departments', function ($query) use ($departmentIds) {
                $query->whereIn('pms_departments.id', $departmentIds);
            })->whereHas('roles', function ($query) {
                $query->whereNotIn('role_key', ['team_leader', 'project_manager']);
            })->with('roles:id,role_name')
                ->withCount([
                    'projects as assigned_projects',
                    'tasks as assigned_tasks',
                    'tasks as pending_tasks' => fn ($tasks) => $tasks->where('status', 'pending'),
                    'tasks as in_progress_tasks' => fn ($tasks) => $tasks->where('status', 'in_progress'),
                    'tasks as completed_tasks' => fn ($tasks) => $tasks->where('pms_tasks.status', 'completed'),
                ])
                ->get(['users.id', 'users.name', 'users.designation']);
            $teamMembersData = $teamMembers->map(function ($member) {
                return [
                    'name' => $member->name,
                    'designation' => $member->designation,
                    'role' => $member->roles->pluck('role_name')->implode(', '),
                    'assigned_projects' => $member->assigned_projects,
                    'assigned_tasks' => $member->assigned_tasks,
                    'pending_tasks' => $member->pending_tasks,
                    'in_progress_tasks' => $member->in_progress_tasks,
                    'completed_tasks' => $member->completed_tasks,
                ];
            });

            return response()->json(['data' => $teamMembersData]);

        } elseif (\App\Modules\Pms\Services\PmsVisibility::allProjects()) {
            $projects = $this->projectTableQuery()
                ->get();

            return response()->json(['data' => $this->setCompletionPercentages($projects)]);
        } else {
            $projects = Projects::query()
                ->where('is_general', false)
                ->where('approval', 'approved')
                ->where(fn ($query) => $query
                    ->whereHas('tasks.users', fn ($users) => $users->where('users.id', $user->id))
                    ->orWhereHas('tasks.subtasks.users', fn ($users) => $users->where('users.id', $user->id)))
                ->with('users.roles:id,role_key,role_name')
                ->withCount([
                    'tasks as total_tasks' => fn ($tasks) => $this->assignedTaskConstraint($tasks, $user->id),
                    'tasks as completed_tasks' => fn ($tasks) => $this->assignedTaskConstraint($tasks, $user->id)->where('pms_tasks.status', 'completed'),
                    'subtasks as total_subtasks' => fn ($subtasks) => $subtasks->whereHas('users', fn ($users) => $users->where('users.id', $user->id)),
                    'subtasks as completed_subtasks' => fn ($subtasks) => $subtasks
                        ->whereHas('users', fn ($users) => $users->where('users.id', $user->id))
                        ->where('pms_subtasks.status', 'completed'),
                ])
                ->get(['pms_projects.id', 'pms_projects.name', 'pms_projects.image', 'pms_projects.start_date', 'pms_projects.end_date', 'pms_projects.status']);

            return response()->json(['data' => $this->setCompletionPercentages($projects)]);
        }
    }

    private function projectTableQuery()
    {
        return Projects::query()
            ->where('is_general', false)
            ->with('users.roles:id,role_key,role_name')
            ->withCount([
                'tasks as total_tasks',
                'tasks as completed_tasks' => fn ($tasks) => $tasks->where('status', 'completed'),
                'subtasks as total_subtasks',
                'subtasks as completed_subtasks' => fn ($subtasks) => $subtasks->where('pms_subtasks.status', 'completed'),
            ])
            ->addSelect(['pms_projects.id', 'pms_projects.name', 'pms_projects.image', 'pms_projects.start_date', 'pms_projects.end_date', 'pms_projects.status']);
    }

    private function assignedTaskConstraint($query, int $userId)
    {
        return $query->where(fn ($tasks) => $tasks
            ->whereHas('users', fn ($users) => $users->where('users.id', $userId))
            ->orWhereHas('subtasks.users', fn ($users) => $users->where('users.id', $userId)));
    }

    private function setCompletionPercentages($projects)
    {
        return $projects->each(function ($project) {
            $total = $project->total_tasks + $project->total_subtasks;
            $completed = $project->completed_tasks + $project->completed_subtasks;
            $project->completion_percentage = $total > 0 ? round(($completed / $total) * 100, 2) : 0;
        });
    }

    public function timeTrackingDashBoard(Request $request)
    {
        PmsAccess::requirePermission(request(),'time-tracking-dashboard');
        $actor = \App\Modules\Pms\Services\PmsAuth::user();
        $canViewAll = $actor->hasRole('admin') || $actor->hasRole('project_manager');
        $departmentIds = $actor->departments()->pluck('pms_departments.id');

        $users = User::query()->where(function($q){\App\Modules\Pms\Services\PmsCompanyContext::users($q);})
            ->with('roles')
            ->where('status', 1)
            ->whereDoesntHave('roles', fn ($roles) => $roles->where('role_key', 'admin'))
            ->when(! $canViewAll && $actor->hasRole('team_leader'), fn ($query) => $query
                ->whereHas('departments', fn ($departments) => $departments
                    ->whereIn('pms_departments.id', $departmentIds)))
            ->when(! $canViewAll && ! $actor->hasRole('team_leader'), fn ($query) => $query
                ->whereKey($actor->id))
            ->orderBy('name')
            ->get()
            ->map(function (User $user) {
                $user->setAttribute(
                    'is_online',
                    $user->last_seen_at?->gte(now()->subMinutes(2)) ?? false
                );

                return $user;
            });

        if ($request->ajax()) {
            return response()->json(['data' => $users->values()]);
        }

        return view('dashboard.analytics.time-tracking-dashboard');
    }
}
