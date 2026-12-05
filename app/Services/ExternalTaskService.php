<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Сервіс для взаємодії із зовнішнім REST API (JSONPlaceholder /todos).
 *
 * Кожен публічний метод повертає єдиний за структурою масив:
 * [
 *   'success' => bool,        // чи успішний запит
 *   'status'  => int|null,    // HTTP-статус (null, якщо відповіді не було)
 *   'data'    => array|null,  // розпарсені дані відповіді
 *   'error'   => string|null, // опис помилки
 * ]
 */
class ExternalTaskService
{
    private const BASE_URL = 'https://jsonplaceholder.typicode.com';
    private const TIMEOUT  = 5; // секунд

    /**
     * Отримати список зовнішніх задач (GET /todos).
     */
    public function getExternalTasks(): array
    {
        return $this->send('GET', '/todos');
    }

    /**
     * Отримати зовнішню задачу за ідентифікатором (GET /todos/{id}).
     */
    public function getExternalTaskById(int|string $id): array
    {
        return $this->send('GET', "/todos/{$id}");
    }

    /**
     * Експортувати нову задачу на зовнішній сервер (POST /todos).
     *
     * @param array{title: string, completed: bool, userId: int} $data
     */
    public function sendTaskData(array $data): array
    {
        $payload = [
            'title'     => $data['title'] ?? null,
            'completed' => (bool) ($data['completed'] ?? false),
            'userId'    => $data['userId'] ?? null,
        ];

        return $this->send('POST', '/todos', $payload);
    }

    /**
     * Налаштований HTTP-клієнт з таймаутом 5 секунд.
     */
    private function client(): PendingRequest
    {
        return Http::baseUrl(self::BASE_URL)
            ->timeout(self::TIMEOUT)
            ->acceptJson();
    }

    /**
     * Єдина точка виконання запитів: обробка статусів, винятків і логування.
     */
    private function send(string $method, string $uri, array $payload = []): array
    {
        $url = self::BASE_URL . $uri;

        try {
            $response = $method === 'POST'
                ? $this->client()->post($uri, $payload)
                : $this->client()->get($uri);

            return $this->handleResponse($response, $method, $url);
        } catch (ConnectionException $e) {
            // Таймаут, недоступний хост, помилка DNS тощо
            Log::error("External API connection error: {$method} {$url}", [
                'message' => $e->getMessage(),
            ]);

            return $this->result(false, null, null, 'Не вдалося підключитися до зовнішнього сервісу.');
        } catch (Throwable $e) {
            Log::error("External API unexpected error: {$method} {$url}", [
                'message' => $e->getMessage(),
            ]);

            return $this->result(false, null, null, 'Непередбачена помилка під час звернення до зовнішнього сервісу.');
        }
    }

    /**
     * Обробка відповіді: successful() / failed(), json(), логування.
     */
    private function handleResponse(Response $response, string $method, string $url): array
    {
        $status = $response->status();

        if ($response->successful()) {
            Log::info("External API success: {$method} {$url}", [
                'status' => $status,
            ]);

            return $this->result(true, $status, $response->json());
        }

        if ($response->failed()) {
            Log::error("External API failed: {$method} {$url}", [
                'status' => $status,
                'body'   => $response->body(),
            ]);
        }

        return $this->result(false, $status, null, "Зовнішній сервіс повернув помилку (HTTP {$status}).");
    }

    private function result(bool $success, ?int $status, ?array $data, ?string $error = null): array
    {
        return [
            'success' => $success,
            'status'  => $status,
            'data'    => $data,
            'error'   => $error,
        ];
    }
}
