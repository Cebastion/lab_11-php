<?php

namespace App\Http\Controllers;

use App\Services\ExternalTaskService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExternalApiController extends Controller
{
    // Dependency Injection: Laravel сам створює і підставляє сервіс
    public function __construct(private ExternalTaskService $service)
    {
    }

    /**
     * GET /api/external/tasks[?limit=10]
     * Перелік зовнішніх задач.
     */
    public function index(Request $request): JsonResponse
    {
        $result = $this->service->getExternalTasks();

        if (! $result['success']) {
            return $this->error($result);
        }

        $tasks = $result['data'];

        if ($request->filled('limit')) {
            $tasks = array_slice($tasks, 0, max(1, (int) $request->query('limit')));
        }

        return response()->json([
            'success' => true,
            'count'   => count($tasks),
            'data'    => array_values($tasks),
        ]);
    }

    /**
     * GET /api/external/tasks/{id}
     * Зовнішня задача за ідентифікатором.
     */
    public function show(int $id): JsonResponse
    {
        $result = $this->service->getExternalTaskById($id);

        if (! $result['success']) {
            return $this->error($result);
        }

        return response()->json([
            'success' => true,
            'data'    => $result['data'],
        ]);
    }

    /**
     * POST /api/external/tasks/export
     * Експорт задачі на зовнішній сервер.
     */
    public function export(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title'     => 'required|string|max:255',
            'completed' => 'required|boolean',
            'userId'    => 'required|integer|min:1',
        ]);

        $result = $this->service->sendTaskData($validated);

        if (! $result['success']) {
            return $this->error($result);
        }

        return response()->json([
            'success' => true,
            'message' => 'Завдання успішно експортовано.',
            'data'    => $result['data'],
        ], 201);
    }

    /**
     * Єдиний формат відповіді при помилці.
     * 404 від зовнішнього API -> 404, решта збоїв -> 502 Bad Gateway.
     */
    private function error(array $result): JsonResponse
    {
        $code = $result['status'] === 404 ? 404 : 502;

        return response()->json([
            'success' => false,
            'message' => $result['error'],
            'external_status' => $result['status'],
        ], $code);
    }
}
