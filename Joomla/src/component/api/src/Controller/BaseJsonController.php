<?php

declare(strict_types=1);

namespace KaarBooking\Component\KaarBooking\Api\Controller;

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\Utilities\IpHelper;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\TooManyRequests;
use KaarBooking\Component\KaarBooking\Administrator\Domain\Booking\ValidationException;
use KaarBooking\Component\KaarBooking\Administrator\Extension\Services;

abstract class BaseJsonController extends BaseController
{
    protected const API_VERSION = 'v1';

    /**
     * Tasks open to visitors, with how many times the configured limit one address may use.
     * Phones on a mobile network share addresses, so cheap reads get more room.
     */
    protected const VISITOR_TASKS = [];

    private const TITLES = [
        400 => 'Bad Request', 401 => 'Unauthorized', 403 => 'Forbidden', 404 => 'Not Found', 405 => 'Method Not Allowed',
        409 => 'Conflict', 422 => 'Unprocessable Content', 429 => 'Too Many Requests', 500 => 'Internal Server Error', 502 => 'Bad Gateway',
    ];

    private string $requestId = '';

    /** Joomla would answer an unexpected error in another format and could show its details. */
    public function execute($task)
    {
        try {
            if (isset(static::VISITOR_TASKS[$task])) {
                $this->limit('address:' . IpHelper::getIp(), static::VISITOR_TASKS[$task]);
            }

            return parent::execute($task);
        } catch (\Throwable $error) {
            Log::add('Kaar Booking API request ' . $this->requestId() . ' failed: ' . $error->getMessage() . ' in ' . basename($error->getFile()) . ':' . $error->getLine(), Log::ERROR, 'kaarbooking');
            $this->fail(500, 'internal_error', 'Something went wrong. Try again later.');
        }
    }

    protected function respond(mixed $data, int $status = 200, array $meta = []): never
    {
        $data = is_array($data) ? $data : ['data' => $data];
        $problem = $status >= 400 && isset($data['code'], $data['message']);

        if ($problem) {
            // RFC 9457, plus the fields that clients of 0.11 and earlier read.
            $data = [
                'type' => 'about:blank', 'title' => self::TITLES[$status] ?? 'Error', 'status' => $status, 'detail' => (string) $data['message'], 'requestId' => $this->requestId(),
                'error' => ['status' => $status, 'code' => (string) $data['code'], 'detail' => (string) $data['message']],
            ] + $data;
        }

        $data['meta'] = array_merge(['apiVersion' => self::API_VERSION, 'requestId' => $this->requestId()], $data['meta'] ?? [], $meta);
        $body = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
        $this->app->setHeader('Content-Type', $problem ? 'application/problem+json' : 'application/json', true);
        $this->app->setHeader('Cache-Control', 'no-store', true);
        $this->app->setHeader('X-Content-Type-Options', 'nosniff', true);
        $this->app->setHeader('X-Kaar-API-Version', self::API_VERSION, true);
        $this->app->setHeader('X-Request-ID', $this->requestId(), true);
        http_response_code($status);

        // close() ends the request before Joomla would send these itself.
        $this->app->sendHeaders();
        echo $body;
        $this->app->close();
    }

    /** @param array<string, string> $errors Message for each wrong field */
    protected function fail(int $status, string $code, string $message, array $errors = [], int $retryAfter = 0): never
    {
        if ($retryAfter > 0) {
            $this->app->setHeader('Retry-After', (string) $retryAfter, true);
        }

        $this->respond(['code' => $code, 'message' => $message] + ($errors ? ['errors' => $errors] : []), $status);
    }

    /** @param array<string, string> $names Service field => name in the JSON */
    protected function failValidation(ValidationException $error, array $names = []): never
    {
        $field = $names[$error->field] ?? $error->field;

        if ($error instanceof TooManyRequests) {
            $this->fail(429, 'too_many_requests', $error->getMessage(), [], $error->retryAfterSeconds);
        }

        $this->fail(422, $field === 'departureAt' ? 'invalid_departure' : 'invalid_field', $error->getMessage(), [$field => $error->getMessage()]);
    }

    protected function respondCollection(array $items, ?int $total = null): never
    {
        [$limit, $offset] = $this->page();
        $this->respond(['data' => $items], 200, ['pagination' => ['limit' => $limit, 'offset' => $offset, 'count' => count($items), 'total' => $total]]);
    }

    /** Accepts a Kaar access token. Joomla's API login is not involved, so the token works on Kaar routes only. */
    protected function requireAuthenticated(): void
    {
        $server = $this->input->server;
        $header = $server->getString('HTTP_AUTHORIZATION', '') ?: $server->getString('REDIRECT_HTTP_AUTHORIZATION', '');
        $user = $this->services()->apiSessions()->user($header);

        if (!$user) {
            $this->limit('address:' . IpHelper::getIp());
            $this->app->setHeader('WWW-Authenticate', 'Bearer', true);
            $this->fail(401, 'authentication_required', 'Authentication required');
        }

        $this->limit('user:' . (int) $user->id);
        $this->app->loadIdentity($user);
    }

    protected function limit(string $who, int $times = 1, ?int $perMinute = null): void
    {
        $perMinute ??= max(10, min(600, (int) ComponentHelper::getParams('com_kaarbooking')->get('api_rate_limit_per_minute', 60)));
        $wait = $this->services()->rateLimiter()->hit($who, $perMinute * $times);

        if ($wait > 0) {
            $this->fail(429, 'too_many_requests', 'Too many requests. Try again in a minute.', [], $wait);
        }
    }

    /** @return array<string, mixed> */
    protected function jsonBody(): array
    {
        $raw = trim(file_get_contents('php://input') ?: '');
        $data = $raw === '' ? [] : json_decode($raw, true, 32);

        if (!is_array($data) || ($data !== [] && array_is_list($data))) {
            $this->fail(400, 'invalid_json', 'The request body must be a valid JSON object.');
        }

        return $data;
    }

    /** Joomla puts route variables in a different place for POST requests. */
    protected function routeValue(string $name): string
    {
        return $this->input->post->getString($name, '') ?: $this->input->getString($name, '');
    }

    protected function services(): Services
    {
        return $this->app->bootComponent('com_kaarbooking')->services();
    }

    protected function page(): array
    {
        return [max(1, min(100, $this->input->getInt('limit', 25))), max(0, $this->input->getInt('offset', 0))];
    }

    private function requestId(): string
    {
        if ($this->requestId === '') {
            $sent = (string) $this->input->server->getString('HTTP_X_REQUEST_ID', '');
            $this->requestId = preg_match('/^[A-Za-z0-9._:-]{8,80}$/', $sent) === 1 ? $sent : bin2hex(random_bytes(12));
        }

        return $this->requestId;
    }
}
