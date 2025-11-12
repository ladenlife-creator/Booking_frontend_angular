<?php

namespace App\Http\Controllers\V1\Schedule;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Validator;
use App\Models\V1\Schedule\Schedule;
use App\Services\TenantManager;
use Carbon\Carbon;
use Illuminate\Validation\Rule;

class ScheduleController extends Controller
{
    protected TenantManager $tenantManager;

    public function __construct(TenantManager $tenantManager)
    {
        $this->tenantManager = $tenantManager;
    }

    /**
     * Display a listing of schedules
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'entity_type' => 'nullable|string|in:staff,location,service',
                'entity_id' => 'nullable|integer',
                'type' => 'nullable|string|in:regular,exception,holiday,break',
                'day_of_week' => 'nullable|integer|between:0,6',
                'specific_date' => 'nullable|date',
                'is_available' => 'nullable|boolean',
                'search' => 'nullable|string|max:255',
                'sort_by' => 'nullable|string|in:day_of_week,start_time,end_time,type,created_at',
                'sort_order' => 'nullable|string|in:asc,desc',
                'per_page' => 'nullable|integer|min:1|max:100'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $query = Schedule::with('schedulable');

            // Apply filters
            if ($request->has('entity_type') && $request->has('entity_id')) {
                $entityType = 'App\\Models\\V1\\' . ucfirst($request->entity_type) . '\\' . ucfirst($request->entity_type);
                $query->where('schedulable_type', $entityType)
                    ->where('schedulable_id', $request->entity_id);
            }

            if ($request->has('type')) {
                $query->where('type', $request->type);
            }

            if ($request->has('day_of_week')) {
                $query->where('day_of_week', $request->day_of_week);
            }

            if ($request->has('specific_date')) {
                $query->where('specific_date', $request->specific_date);
            }

            if ($request->has('is_available')) {
                $query->where('is_available', $request->boolean('is_available'));
            }

            // Apply search
            if ($request->has('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->whereHas('schedulable', function ($subQ) use ($search) {
                        $subQ->where('name', 'like', "%{$search}%");
                    });
                });
            }

            // Apply sorting
            $sortBy = $request->input('sort_by', 'day_of_week');
            $sortOrder = $request->input('sort_order', 'asc');

            $query->orderBy($sortBy, $sortOrder);

            // Secondary sort by start_time if not already sorting by it
            if ($sortBy !== 'start_time') {
                $query->orderBy('start_time', 'asc');
            }

            $schedules = $query->paginate($request->input('per_page', 20));

            return response()->json([
                'message' => 'Schedules retrieved successfully',
                'data' => $schedules->items(),
                'meta' => [
                    'current_page' => $schedules->currentPage(),
                    'last_page' => $schedules->lastPage(),
                    'per_page' => $schedules->perPage(),
                    'total' => $schedules->total(),
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve schedules: ' . $e->getMessage(),
                'code' => 'SCHEDULES_RETRIEVAL_ERROR'
            ], 500);
        }
    }

    /**
     * Store a newly created schedule
     */
    public function store(Request $request): JsonResponse
    {
        try {
            $currentTenantId = $this->tenantManager->getTenantId() ?? $request->input('tenant_id');

            $validator = Validator::make($request->all(), [
                'tenant_id' => [
                    'sometimes',
                    'integer',
                    Rule::exists('tenants', 'id')->where(function ($query) use ($currentTenantId) {
                        $query->where('id', $currentTenantId);
                    })
                ],
                // Aceita tanto o tipo completo quanto o simples
                'schedulable_type' => 'sometimes|string',
                'entity_type' => 'sometimes|string|in:staff,location,service',
                'schedulable_id' => 'required|integer',
                'type' => 'required|string|in:regular,exception,holiday,break',
                // 'day_of_week' => 'nullable|integer|between:0,6',
                'day_of_week' => 'required_without:specific_date|prohibited_if:specific_date,!null',
                // 'specific_date' => 'nullable|date',
                'specific_date' => 'required_without:day_of_week|prohibited_if:day_of_week,!null',
                'start_time' => 'required|date_format:H:i:s',
                'end_time' => 'required|date_format:H:i:s|after:start_time',
                'is_available' => 'boolean',
                'notes' => 'nullable|string|max:1000',
                'effective_from' => 'nullable|date',
                'effective_until' => 'nullable|date|after_or_equal:effective_from'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $validated = $validator->validated();
            $tenantId = $validated['tenant_id'] ?? $currentTenantId;

            // Ensure tenant_id is set
            if (!$tenantId) {
                return response()->json([
                    'message' => 'Tenant context is required',
                    'code' => 'TENANT_REQUIRED'
                ], 400);
            }

            // Validate schedulable entity exists
            $entityClass = $request->schedulable_type;
            if (!class_exists($entityClass)) {
                return response()->json([
                    'message' => 'Invalid schedulable type',
                    'code' => 'INVALID_ENTITY_TYPE'
                ], 422);
            }

            $entity = $entityClass::find($request->schedulable_id);
            if (!$entity) {
                return response()->json([
                    'message' => 'Schedulable entity not found',
                    'code' => 'ENTITY_NOT_FOUND'
                ], 404);
            }

            // Validate that either day_of_week or specific_date is provided, but not both
            if (($request->filled('day_of_week') && $request->filled('specific_date')) ||
                (!$request->filled('day_of_week') && !$request->filled('specific_date'))
            ) {
                return response()->json([
                    'message' => 'Either day_of_week or specific_date must be provided, but not both',
                    'code' => 'INVALID_DATE_SPECIFICATION'
                ], 422);
            }


            // Additional validation for break times
            if ($request->type === 'break' && !$request->boolean('is_available', true)) {
                // Breaks should typically have is_available = false
                $validated['is_available'] = false;
            }

            // Check for overlapping schedules
            $overlappingQuery = Schedule::where('schedulable_type', $entityClass)
                ->where('schedulable_id', $request->schedulable_id)
                ->where('is_available', true);

            if ($request->has('specific_date')) {
                $overlappingQuery->where('specific_date', $request->specific_date);
            } else {
                $overlappingQuery->where('day_of_week', $request->day_of_week)
                    ->whereNull('specific_date');
            }

            $overlapping = $overlappingQuery->where(function ($query) use ($request) {
                $query->whereBetween('start_time', [$request->start_time, $request->end_time])
                    ->orWhereBetween('end_time', [$request->start_time, $request->end_time])
                    ->orWhere(function ($q) use ($request) {
                        $q->where('start_time', '<=', $request->start_time)
                            ->where('end_time', '>=', $request->end_time);
                    });
            })->exists();

            if ($overlapping) {
                return response()->json([
                    'message' => 'Schedule overlaps with existing schedule',
                    'code' => 'SCHEDULE_OVERLAP'
                ], 422);
            }

            $schedule = Schedule::create(array_merge(
                $validated,
                [
                    'tenant_id' => $tenantId,
                    'schedulable_type' => $entityClass,
                    'schedulable_id' => $request->schedulable_id
                ]
            ));

            $schedule->load('schedulable');

            return response()->json([
                'message' => 'Schedule created successfully',
                'data' => $schedule
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to create schedule: ' . $e->getMessage(),
                'code' => 'SCHEDULE_CREATION_ERROR'
            ], 500);
        }
    }

    /**
     * Display the specified schedule
     */
    public function show(int|string $id): JsonResponse
    {
        try {
            $schedule = Schedule::with('schedulable')->findOrFail($id);

            return response()->json([
                'message' => 'Schedule retrieved successfully',
                'data' => $schedule
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Schedule not found',
                'code' => 'SCHEDULE_NOT_FOUND'
            ], 404);
        }
    }

    /**
     * Update the specified schedule
     */
    public function update(Request $request, int $id): JsonResponse
    {
        try {
            $schedule = Schedule::with('schedulable')->findOrFail($id);
            $currentTenantId = $this->tenantManager->getTenantId() ?? $schedule->tenant_id;

            $validator = Validator::make($request->all(), [
                'tenant_id' => [
                    'sometimes',
                    'integer',
                    Rule::exists('tenants', 'id')->where(function ($query) use ($currentTenantId) {
                        $query->where('id', $currentTenantId);
                    })
                ],
                'day_of_week' => 'sometimes|integer|between:0,6',
                'start_time' => 'sometimes|date_format:H:i:s',
                'end_time' => 'sometimes|date_format:H:i:s',
                'break_start' => 'nullable|date_format:H:i:s',
                'break_end' => 'nullable|date_format:H:i:s',
                'is_available' => 'sometimes|boolean'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $validated = $validator->validated();

            // Validate time consistency
            $startTime = $validated['start_time'] ?? $schedule->start_time;
            $endTime = $validated['end_time'] ?? $schedule->end_time;

            if (Carbon::parse($endTime)->lte(Carbon::parse($startTime))) {
                return response()->json([
                    'message' => 'End time must be after start time',
                    'code' => 'INVALID_TIME_RANGE'
                ], 422);
            }

            // Validate break times if provided
            if (isset($validated['break_start']) && isset($validated['break_end'])) {
                $breakStart = Carbon::parse($validated['break_start']);
                $breakEnd = Carbon::parse($validated['break_end']);
                $start = Carbon::parse($startTime);
                $end = Carbon::parse($endTime);

                if ($breakStart->lt($start) || $breakEnd->gt($end) || $breakEnd->lte($breakStart)) {
                    return response()->json([
                        'message' => 'Invalid break times',
                        'code' => 'INVALID_BREAK_TIMES'
                    ], 422);
                }
            }

            // Check for overlapping schedules (exclude current schedule)
            if (isset($validated['day_of_week']) || isset($validated['start_time']) || isset($validated['end_time'])) {
                $dayOfWeek = $validated['day_of_week'] ?? $schedule->day_of_week;

                $overlapping = Schedule::where('schedulable_type', $schedule->schedulable_type)
                    ->where('schedulable_id', $schedule->schedulable_id)
                    ->where('day_of_week', $dayOfWeek)
                    ->where('is_available', true)
                    ->where('id', '!=', $id)
                    ->where(function ($query) use ($startTime, $endTime) {
                        $query->whereBetween('start_time', [$startTime, $endTime])
                            ->orWhereBetween('end_time', [$startTime, $endTime])
                            ->orWhere(function ($q) use ($startTime, $endTime) {
                                $q->where('start_time', '<=', $startTime)
                                    ->where('end_time', '>=', $endTime);
                            });
                    })
                    ->exists();

                if ($overlapping) {
                    return response()->json([
                        'message' => 'Schedule overlaps with existing schedule',
                        'code' => 'SCHEDULE_OVERLAP'
                    ], 422);
                }
            }

            $schedule->update($validated);

            return response()->json([
                'message' => 'Schedule updated successfully',
                'data' => $schedule->fresh('schedulable')
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update schedule: ' . $e->getMessage(),
                'code' => 'SCHEDULE_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Remove the specified schedule
     */
    public function destroy(int $id): JsonResponse
    {
        try {
            $schedule = Schedule::findOrFail($id);

            // Check if schedule has future bookings (if applicable)
            // This would depend on your booking system implementation

            $schedule->delete();

            return response()->json([
                'message' => 'Schedule deleted successfully'
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to delete schedule: ' . $e->getMessage(),
                'code' => 'SCHEDULE_DELETION_ERROR'
            ], 500);
        }
    }

    /**
     * Get schedule for specific entity
     */
    public function getEntitySchedule(string $type, int $id): JsonResponse
    {
        try {
            $entityClass = 'App\\Models\\V1\\' . ucfirst($type) . '\\' . ucfirst($type);

            if (!class_exists($entityClass)) {
                return response()->json([
                    'message' => 'Invalid entity type',
                    'code' => 'INVALID_ENTITY_TYPE'
                ], 422);
            }

            $entity = $entityClass::find($id);
            if (!$entity) {
                return response()->json([
                    'message' => 'Entity not found',
                    'code' => 'ENTITY_NOT_FOUND'
                ], 404);
            }

            $schedules = $entity->schedules()
                ->active()
                ->orderBy('day_of_week')
                ->orderBy('start_time')
                ->get()
                ->groupBy('day_of_week');

            // Format schedules by day
            $formattedSchedules = [];
            for ($i = 0; $i <= 6; $i++) {
                $daySchedules = $schedules->get($i, collect());
                $formattedSchedules[$i] = [
                    'day_name' => $this->getDayName($i),
                    'schedules' => $daySchedules->map(function ($schedule) {
                        return [
                            'id' => $schedule->id,
                            'start_time' => $schedule->start_time,
                            'end_time' => $schedule->end_time,
                            'break_start' => $schedule->break_start,
                            'break_end' => $schedule->break_end,
                            'working_duration' => $schedule->getWorkingDuration(),
                            'has_break' => $schedule->hasBreak()
                        ];
                    })
                ];
            }

            return response()->json([
                'message' => 'Entity schedule retrieved successfully',
                'data' => [
                    'entity' => [
                        'type' => $type,
                        'id' => $id,
                        'name' => $entity->name ?? 'Unknown'
                    ],
                    'schedules' => $formattedSchedules
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve entity schedule: ' . $e->getMessage(),
                'code' => 'ENTITY_SCHEDULE_ERROR'
            ], 500);
        }
    }

    /**
     * Update schedule for specific entity
     */
    public function updateEntitySchedule(Request $request, string $type, int $id): JsonResponse
    {
        try {
            $entityClass = 'App\\Models\\V1\\' . ucfirst($type) . '\\' . ucfirst($type);

            if (!class_exists($entityClass)) {
                return response()->json([
                    'message' => 'Invalid entity type',
                    'code' => 'INVALID_ENTITY_TYPE'
                ], 422);
            }

            $entity = $entityClass::find($id);
            if (!$entity) {
                return response()->json([
                    'message' => 'Entity not found',
                    'code' => 'ENTITY_NOT_FOUND'
                ], 404);
            }

            $validator = Validator::make($request->all(), [
                'schedules' => 'required|array|max:21', // Max 3 schedules per day * 7 days
                'schedules.*.day_of_week' => 'required|integer|between:0,6',
                'schedules.*.start_time' => 'required|date_format:H:i:s',
                'schedules.*.end_time' => 'required|date_format:H:i:s|after:schedules.*.start_time',
                'schedules.*.break_start' => 'nullable|date_format:H:i:s',
                'schedules.*.break_end' => 'nullable|date_format:H:i:s|after:schedules.*.break_start',
                'replace_existing' => 'boolean'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Validate overlapping schedules within the request
            $schedulesByDay = collect($request->schedules)->groupBy('day_of_week');
            foreach ($schedulesByDay as $daySchedules) {
                $sortedSchedules = $daySchedules->sortBy('start_time');
                for ($i = 0; $i < count($sortedSchedules) - 1; $i++) {
                    $current = $sortedSchedules->values()[$i];
                    $next = $sortedSchedules->values()[$i + 1];

                    if (Carbon::parse($current['end_time'])->gt(Carbon::parse($next['start_time']))) {
                        return response()->json([
                            'message' => 'Overlapping schedules detected for day ' . $current['day_of_week'],
                            'code' => 'SCHEDULE_OVERLAP'
                        ], 422);
                    }
                }
            }

            // Replace existing schedules if requested
            if ($request->boolean('replace_existing', true)) {
                $entity->schedules()->delete();
            }

            $createdSchedules = [];
            foreach ($request->schedules as $scheduleData) {
                $schedule = $entity->schedules()->create(array_merge($scheduleData, [
                    'tenant_id' => $this->tenantManager->getTenantId(),
                    'schedulable_type' => $entityClass,
                    'schedulable_id' => $id,
                    'is_available' => true
                ]));
                $createdSchedules[] = $schedule;
            }

            return response()->json([
                'message' => 'Entity schedule updated successfully',
                'data' => $createdSchedules,
                'count' => count($createdSchedules)
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to update entity schedule: ' . $e->getMessage(),
                'code' => 'ENTITY_SCHEDULE_UPDATE_ERROR'
            ], 500);
        }
    }

    /**
     * Bulk create schedules
     */
    public function bulkCreate(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'schedules' => 'required|array|min:1|max:100',
                'schedules.*.schedulable_type' => 'sometimes|string',
                'schedules.*.entity_type' => 'sometimes|string|in:staff,location,service',
                'schedules.*.schedulable_id' => 'required|integer',
                'schedules.*.type' => 'required|string|in:regular,exception,holiday,break',
                'schedules.*.day_of_week' => 'nullable|integer|between:0,6',
                'schedules.*.specific_date' => 'nullable|date',
                'schedules.*.start_time' => 'required|date_format:H:i:s',
                'schedules.*.end_time' => 'required|date_format:H:i:s',
                'schedules.*.is_available' => 'boolean',
                'schedules.*.notes' => 'nullable|string|max:1000',
                'schedules.*.effective_from' => 'nullable|date',
                'schedules.*.effective_until' => 'nullable|date'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $createdSchedules = [];
            $errors = [];

            foreach ($request->schedules as $index => $scheduleData) {
                try {
                    // Determinar o schedulable_type correto
                    $entityClass = $this->resolveSchedulableTypeFromArray($scheduleData);
                    if (!$entityClass) {
                        $errors[$index] = 'Invalid or missing entity type';
                        continue;
                    }

                    $entity = $entityClass::find($scheduleData['schedulable_id']);
                    if (!$entity) {
                        $errors[$index] = 'Schedulable entity not found';
                        continue;
                    }

                    // Validate time consistency
                    if (Carbon::parse($scheduleData['end_time'])->lte(Carbon::parse($scheduleData['start_time']))) {
                        $errors[$index] = 'End time must be after start time';
                        continue;
                    }

                    $schedule = Schedule::create(array_merge($scheduleData, [
                        'tenant_id' => $this->tenantManager->getTenantId(),
                        'schedulable_type' => $entityClass,
                        'is_available' => $scheduleData['is_available'] ?? true
                    ]));

                    $createdSchedules[] = $schedule;
                } catch (\Exception $e) {
                    $errors[$index] = $e->getMessage();
                }
            }

            $response = [
                'message' => count($createdSchedules) . ' schedules created successfully',
                'data' => $createdSchedules,
                'created_count' => count($createdSchedules),
                'total_count' => count($request->schedules)
            ];

            if (!empty($errors)) {
                $response['errors'] = $errors;
                $response['error_count'] = count($errors);
            }

            return response()->json($response, empty($errors) ? 201 : 207);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to bulk create schedules: ' . $e->getMessage(),
                'code' => 'BULK_CREATE_ERROR'
            ], 500);
        }
    }

    /**
     * Bulk delete schedules
     */
    public function bulkDelete(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'schedule_ids' => 'required|array|min:1|max:100',
                'schedule_ids.*' => 'integer|exists:schedules,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $deletedCount = Schedule::whereIn('id', $request->schedule_ids)
                ->where('tenant_id', $this->tenantManager->getTenantId())
                ->delete();

            return response()->json([
                'message' => $deletedCount . ' schedules deleted successfully',
                'deleted_count' => $deletedCount,
                'requested_count' => count($request->schedule_ids)
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to bulk delete schedules: ' . $e->getMessage(),
                'code' => 'BULK_DELETE_ERROR'
            ], 500);
        }
    }

    /**
     * Get available time slots for an entity on a specific day
     */
    public function getAvailableSlots(Request $request, string $type, int $id): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'date' => 'required|date|after_or_equal:today',
                'duration' => 'required|integer|min:15|max:480', // 15 minutes to 8 hours
                'buffer_time' => 'nullable|integer|min:0|max:60' // Buffer between appointments
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $entityClass = 'App\\Models\\V1\\' . ucfirst($type) . '\\' . ucfirst($type);

            if (!class_exists($entityClass)) {
                return response()->json([
                    'message' => 'Invalid entity type',
                    'code' => 'INVALID_ENTITY_TYPE'
                ], 422);
            }

            $entity = $entityClass::find($id);
            if (!$entity) {
                return response()->json([
                    'message' => 'Entity not found',
                    'code' => 'ENTITY_NOT_FOUND'
                ], 404);
            }

            $date = Carbon::parse($request->date);
            $dayOfWeek = $date->dayOfWeek;
            $duration = $request->duration;
            $bufferTime = $request->input('buffer_time', 0);

            // Get schedules for the day
            $schedules = $entity->schedules()
                ->where('day_of_week', $dayOfWeek)
                ->active()
                ->orderBy('start_time')
                ->get();

            if ($schedules->isEmpty()) {
                return response()->json([
                    'message' => 'No schedules found for the specified day',
                    'data' => [
                        'date' => $date->format('Y-m-d'),
                        'day_name' => $this->getDayName($dayOfWeek),
                        'available_slots' => []
                    ]
                ]);
            }

            // Get existing bookings for the date (this would depend on your booking system)
            // $existingBookings = $entity->bookings()->whereDate('start_time', $date)->get();

            $availableSlots = [];

            foreach ($schedules as $schedule) {
                $startTime = Carbon::parse($date->format('Y-m-d') . ' ' . $schedule->start_time);
                $endTime = Carbon::parse($date->format('Y-m-d') . ' ' . $schedule->end_time);

                // Generate time slots
                $currentTime = $startTime->copy();
                while ($currentTime->copy()->addMinutes($duration)->lte($endTime)) {
                    // Skip break time if exists
                    if ($schedule->hasBreak()) {
                        $breakStart = Carbon::parse($date->format('Y-m-d') . ' ' . $schedule->break_start);
                        $breakEnd = Carbon::parse($date->format('Y-m-d') . ' ' . $schedule->break_end);

                        if ($currentTime->lt($breakEnd) && $currentTime->copy()->addMinutes($duration)->gt($breakStart)) {
                            $currentTime = $breakEnd->copy();
                            continue;
                        }
                    }

                    // Check if slot is available (not booked)
                    // This would need to be implemented based on your booking system
                    $slotEnd = $currentTime->copy()->addMinutes($duration);

                    $availableSlots[] = [
                        'start_time' => $currentTime->format('H:i:s'),
                        'end_time' => $slotEnd->format('H:i:s'),
                        'datetime' => $currentTime->format('Y-m-d H:i:s'),
                        'duration_minutes' => $duration
                    ];

                    $currentTime->addMinutes($duration + $bufferTime);
                }
            }

            return response()->json([
                'message' => 'Available slots retrieved successfully',
                'data' => [
                    'entity' => [
                        'type' => $type,
                        'id' => $id,
                        'name' => $entity->name ?? 'Unknown'
                    ],
                    'date' => $date->format('Y-m-d'),
                    'day_name' => $this->getDayName($dayOfWeek),
                    'requested_duration' => $duration,
                    'buffer_time' => $bufferTime,
                    'available_slots' => $availableSlots,
                    'slot_count' => count($availableSlots)
                ]
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'message' => 'Failed to retrieve available slots: ' . $e->getMessage(),
                'code' => 'AVAILABLE_SLOTS_ERROR'
            ], 500);
        }
    }

    /**
     * Helper method to get day name
     */
    private function getDayName(int $dayOfWeek): string
    {
        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        return $days[$dayOfWeek] ?? 'Unknown';
    }

    /**
     * Resolve schedulable_type from request
     */
    private function resolveSchedulableType(Request $request): ?string
    {
        // Se já tem o tipo completo, usa ele
        if ($request->has('schedulable_type') && class_exists($request->schedulable_type)) {
            return $request->schedulable_type;
        }

        // Se tem entity_type, converte para o tipo completo
        if ($request->has('entity_type')) {
            return $this->getFullEntityClass($request->entity_type);
        }

        // Se schedulable_type é um tipo simples (staff, location, service)
        if ($request->has('schedulable_type')) {
            $simpleType = strtolower($request->schedulable_type);
            if (in_array($simpleType, ['staff', 'location', 'service'])) {
                return $this->getFullEntityClass($simpleType);
            }
        }

        return null;
    }

    /**
     * Resolve schedulable_type from array data
     */
    private function resolveSchedulableTypeFromArray(array $data): ?string
    {
        // Se já tem o tipo completo, usa ele
        if (isset($data['schedulable_type']) && class_exists($data['schedulable_type'])) {
            return $data['schedulable_type'];
        }

        // Se tem entity_type, converte para o tipo completo
        if (isset($data['entity_type'])) {
            return $this->getFullEntityClass($data['entity_type']);
        }

        // Se schedulable_type é um tipo simples
        if (isset($data['schedulable_type'])) {
            $simpleType = strtolower($data['schedulable_type']);
            if (in_array($simpleType, ['staff', 'location', 'service'])) {
                return $this->getFullEntityClass($simpleType);
            }
        }

        return null;
    }

    /**
     * Get full entity class name from simple type
     */
    private function getFullEntityClass(string $entityType): string
    {
        $typeMap = [
            'staff' => 'App\\Models\\V1\\Staff\\Staff',
            'location' => 'App\\Models\\V1\\Location\\Location',
            'service' => 'App\\Models\\V1\\Service\\Service',
        ];

        return $typeMap[strtolower($entityType)] ?? '';
    }
}
