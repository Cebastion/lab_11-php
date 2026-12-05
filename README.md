# Лабораторна робота № 11

**Тема:** Laravel. HTTP-клієнт та інтеграція зовнішніх API
**Проєкт:** Task Tracker
**Виконав:** Косенко Дмитро РОманович ІКМ-224Д

## Мета роботи

Навчитися виконувати HTTP-запити до сторонніх сервісів у Laravel за допомогою фасаду `Http`, ізолювати логіку інтеграції в окремих сервісних класах, обробляти помилки мережі та інтегрувати отримані дані в проєкт Task Tracker.

## Завдання

Розширити Task Tracker: створити сервіс для взаємодії із зовнішнім REST API ([JSONPlaceholder](https://jsonplaceholder.typicode.com), ресурс `/todos`), обробляти статуси відповідей, логувати результати та реалізувати API-ендпоінти для перегляду й експорту завдань.

## Структура доданих файлів

```
app/
├── Services/ExternalTaskService.php
└── Http/Controllers/ExternalApiController.php
routes/api.php
```

---

## Хід роботи

### Крок 0. Підготовка

Якщо файл `routes/api.php` ще не існує (Laravel 11+), його потрібно підключити командою:

```bash
php artisan install:api
```

### Крок 1. Створення сервісного класу

Створено файл `app/Services/ExternalTaskService.php` (`mkdir app/Services`, якщо каталогу немає). Підключено фасад `Illuminate\Support\Facades\Http`. Реалізовано три методи:

| Метод | HTTP-запит | Призначення |
|---|---|---|
| `getExternalTasks()` | `GET https://jsonplaceholder.typicode.com/todos` | Список зовнішніх задач |
| `getExternalTaskById($id)` | `GET https://jsonplaceholder.typicode.com/todos/{id}` | Задача за ідентифікатором |
| `sendTaskData(array $data)` | `POST https://jsonplaceholder.typicode.com/todos` | Експорт нової задачі (`title`, `completed`, `userId`) |

HTTP-клієнт налаштовується в одному місці:

```php
private function client(): PendingRequest
{
    return Http::baseUrl(self::BASE_URL)
        ->timeout(self::TIMEOUT)   // 5 секунд
        ->acceptJson();
}
```

Усі методи повертають однакову структуру, зручну для контролера:

```php
['success' => bool, 'status' => ?int, 'data' => ?array, 'error' => ?string]
```

### Крок 2. Обробка відповідей та виняткових ситуацій

- Успішність перевіряється через `$response->successful()` (2xx) та `$response->failed()` (4xx/5xx).
- Дані з відповіді вилучаються в масив методом `$response->json()`.
- Встановлено таймаут очікування `Http::timeout(5)`.
- Мережеві збої (таймаут, відсутність з'єднання, помилка DNS) перехоплюються через `ConnectionException`. Решта несподіваних помилок обробляється через `Throwable`. Застосунок у такому разі не падає, а повертає контрольовану відповідь.

```php
private function handleResponse(Response $response, string $method, string $url): array
{
    $status = $response->status();

    if ($response->successful()) {
        Log::info("External API success: {$method} {$url}", ['status' => $status]);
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
```

### Крок 3. Логування взаємодії

Використано фасад `Illuminate\Support\Facades\Log`:

- `Log::info` фіксує успішні запити з методом, URL та статус-кодом;
- `Log::error` фіксує HTTP-помилки (з тілом відповіді) та збої підключення (з текстом винятку).

Записи зберігаються у `storage/logs/laravel.log`.

### Крок 4. Контролер і маршрути

Контролер створено командою:

```bash
php artisan make:controller ExternalApiController
```

`ExternalTaskService` впроваджується через Dependency Injection у конструктор:

```php
public function __construct(private ExternalTaskService $service) {}
```

Методи контролера:

- `index()` — перелік зовнішніх задач (необов'язковий параметр `?limit=N`);
- `show($id)` — задача за ідентифікатором;
- `export(Request $request)` — валідація (`title`, `completed`, `userId`) та експорт задачі.

Якщо зовнішній сервіс повернув 404, контролер відповідає 404, а за інших збоїв повертає **502 Bad Gateway**.

Маршрути в `routes/api.php`:

```php
Route::prefix('external')->group(function () {
    Route::get('/tasks', [ExternalApiController::class, 'index']);
    Route::get('/tasks/{id}', [ExternalApiController::class, 'show'])->whereNumber('id');
    Route::post('/tasks/export', [ExternalApiController::class, 'export']);
});
```

Перевірити зареєстровані маршрути можна командою `php artisan route:list --path=external`.

| Метод | URL | Опис |
|---|---|---|
| GET | `/api/external/tasks` | Список зовнішніх задач |
| GET | `/api/external/tasks/{id}` | Зовнішня задача за ID |
| POST | `/api/external/tasks/export` | Експорт задачі |

### Крок 5. Тестування (Postman)

Запуск сервера: `php artisan serve`. Базова адреса: `http://127.0.0.1:8000`.

#### 5.1. Список задач — `GET /api/external/tasks?limit=2`

Очікувана відповідь (**200 OK**):

```json
{
  "success": true,
  "count": 2,
  "data": [
    { "userId": 1, "id": 1, "title": "delectus aut autem", "completed": false },
    { "userId": 1, "id": 2, "title": "quis ut nam facilis et officia qui", "completed": false }
  ]
}
```

_Скріншот Postman:_ `![GET list](screenshots/get-list.png)`
<img src="./screenshots/get-list.png">

#### 5.2. Задача за ID — `GET /api/external/tasks/1`

Очікувана відповідь (**200 OK**):

```json
{
  "success": true,
  "data": { "userId": 1, "id": 1, "title": "delectus aut autem", "completed": false }
}
```

_Скріншот Postman:_ `![GET by id](screenshots/get-by-id.png)`
<img src="./screenshots/get-by-id.png">

#### 5.3. Неіснуюча задача — `GET /api/external/tasks/9999`

Очікувана відповідь (**404 Not Found**):

```json
{
  "success": false,
  "message": "Зовнішній сервіс повернув помилку (HTTP 404).",
  "external_status": 404
}
```

#### 5.4. Експорт — `POST /api/external/tasks/export`

Заголовки: `Accept: application/json`, `Content-Type: application/json`

Тіло запиту:

```json
{ "title": "Prepare lab report", "completed": false, "userId": 1 }
```

Очікувана відповідь (**201 Created**). JSONPlaceholder лише імітує створення, тому ID завжди 201:

```json
{
  "success": true,
  "message": "Завдання успішно експортовано.",
  "data": { "title": "Prepare lab report", "completed": false, "userId": 1, "id": 201 }
}
```

_Скріншот Postman:_ `![POST export](screenshots/post-export.png)`
<img src="./screenshots/post-export.png">

Якщо поля не пройдуть валідацію (наприклад, відсутній `title`), повертається **422 Unprocessable Entity**.

#### 5.5. Перевірка збою підключення

Щоб перевірити обробку мережевих помилок, тимчасово вимкніть інтернет або змініть `BASE_URL` на неіснуючий домен. Очікувана відповідь — **502 Bad Gateway**:

```json
{
  "success": false,
  "message": "Не вдалося підключитися до зовнішнього сервісу.",
  "external_status": null
}
```

#### 5.6. Перевірка логів (`storage/logs/laravel.log`)

Приклад записів:

```
[2026-12-05 12:00:01] local.INFO: External API success: GET https://jsonplaceholder.typicode.com/todos {"status":200}
[2026-12-05 12:00:15] local.INFO: External API success: GET https://jsonplaceholder.typicode.com/todos/1 {"status":200}
[2026-12-05 12:00:30] local.ERROR: External API failed: GET https://jsonplaceholder.typicode.com/todos/9999 {"status":404,"body":"{}"}
[2026-12-05 12:00:45] local.INFO: External API success: POST https://jsonplaceholder.typicode.com/todos {"status":201}
[2026-12-05 12:01:10] local.ERROR: External API connection error: GET https://jsonplaceholder.typicode.com/todos {"message":"cURL error 6: Could not resolve host ..."}
```

_Скріншот логів:_ `![logs](screenshots/laravel-log.png)`
<img src="./screenshots/laravel-log.png">
---

## Результат

Створено сервісний клас `app/Services/ExternalTaskService.php`, який взаємодіє із зовнішнім REST API JSONPlaceholder, і контролер `ExternalApiController`, що використовує його через Dependency Injection. Запити виконуються через фасад `Http` із таймаутом 5 секунд. Відповіді перевіряються методами `successful()` / `failed()`, а дані вилучаються через `json()`. Усі операції логуються (`Log::info` / `Log::error`). Ендпоінти зареєстровано в `routes/api.php`.

## Висновки

1. Фасад `Http` у Laravel дозволяє виконувати GET- і POST-запити до сторонніх сервісів у кілька рядків коду, а `timeout()` захищає застосунок від тривалого очікування відповіді.
2. Винесення інтеграційної логіки в `ExternalTaskService` відокремлює її від контролера. Контролер лише приймає запит і формує JSON-відповідь, а сервіс легко тестувати й повторно використовувати.
3. Обробка статусів (`successful()`, `failed()`) і виняткових ситуацій (`ConnectionException`) робить інтеграцію стійкою до збоїв: користувач отримує зрозумілу відповідь (404 / 502) замість «білого екрана» з помилкою 500.
4. Логування через `Log::info` / `Log::error` дає змогу відстежувати всі звернення до зовнішнього API та швидко діагностувати проблеми.
5. Dependency Injection спрощує підстановку сервісу в контролер, а за потреби дозволяє замінити його (наприклад, на mock) під час тестування.

## Контрольні запитання (для захисту)

1. **Чим відрізняються `successful()` і `failed()`?** `successful()` повертає `true` для статусів 2xx, а `failed()` — для статусів 4xx та 5xx.
2. **Що станеться, якщо зовнішній сервіс не відповість за 5 секунд?** Буде викинуто `ConnectionException`, яку сервіс перехопить, залогує через `Log::error` і поверне контролеру результат із `success = false`.
3. **Чому `Http::get()` не кидає виняток при статусі 404?** За замовчуванням Laravel не кидає винятки для HTTP-помилок. Щоб вони виникали, використовують `->throw()`.
4. **Навіщо потрібен сервісний клас?** Він ізолює бізнес-логіку інтеграції, зменшує дублювання та спрощує тестування й супровід.
