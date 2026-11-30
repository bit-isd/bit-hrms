<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\Rule;

class AuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'search' => 'nullable|string|max:255',
            'action' => 'nullable|string|max:100',
            'module' => 'nullable|string|max:50',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'per_page' => 'nullable|integer|min:1|max:100',
            'sort_by' => ['nullable', Rule::in(['created_at', 'username', 'user_name', 'action', 'module', 'description', 'ip_address', 'changes'])],
            'sort_direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $query = AuditLog::with('user:id,name');

        if ($search = trim($request->input('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('username', "%{$search}%")
                    ->orWhereLike('action', "%{$search}%")
                    ->orWhereLike('module', "%{$search}%")
                    ->orWhereLike('description', "%{$search}%")
                    ->orWhereLike('ip_address', "%{$search}%")
                    ->orWhereLike('record_type', "%{$search}%")
                    ->orWhereLike('record_id', "%{$search}%")
                    ->orWhereHas('user', fn($user) => $user->whereLike('name', "%{$search}%"));
            });
        }

        if ($action = $request->input('action')) {
            $query->where('action', $action);
        }

        if ($module = $request->input('module')) {
            $query->where('module', $module);
        }

        if ($from = $request->input('from')) {
            $query->whereDate('created_at', '>=', $from);
        }

        if ($to = $request->input('to')) {
            $query->whereDate('created_at', '<=', $to);
        }

        $perPage = min(max($request->integer('per_page', 25), 10), 100);
        $sort = $request->input('sort_by');
        $direction = $request->input('sort_direction', 'asc');
        if ($sort === 'user_name') {
            $query->orderBy(User::select('name')->whereColumn('users.id', 'audit_logs.user_id'), $direction);
        } elseif ($sort === 'changes') {
            $query->orderByRaw("CASE WHEN previous_values IS NOT NULL OR new_values IS NOT NULL THEN 1 ELSE 0 END {$direction}");
        } elseif ($sort) {
            $query->orderBy("audit_logs.{$sort}", $direction);
        } else {
            $query->orderByDesc('created_at');
        }
        $logs = $query->orderByDesc('audit_logs.id')->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $logs->items(),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'total' => $logs->total(),
                'per_page' => $logs->perPage(),
                'actions' => AuditLog::query()->select('action')->distinct()->orderBy('action')->pluck('action'),
                'modules' => AuditLog::query()->select('module')->distinct()->orderBy('module')->pluck('module'),
            ]
        ]);
    }
}
