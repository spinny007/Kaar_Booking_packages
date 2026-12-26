<?php

declare(strict_types=1);

namespace KaarBooking\Tests\E2e;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use Symfony\Component\Yaml\Yaml;

/** Compares real responses with openapi.yaml. */
final class Contract
{
    private const ID = 'https://kaar.test/openapi.json';
    /** @var array<string, mixed> */
    private array $spec;
    private Validator $validator;
    /** @var array<string, true> Operations that answered with a described success */
    private array $succeeded = [];

    public function __construct(string $file)
    {
        $this->spec = Yaml::parseFile($file);
        $this->validator = new Validator();
        $this->validator->resolver()->registerRaw(json_encode(Yaml::parseFile($file, Yaml::PARSE_OBJECT_FOR_MAP), JSON_THROW_ON_ERROR), self::ID);
    }

    /** @return array<string, array<string, mixed>> "GET /path" => operation */
    public function operations(): array
    {
        $operations = [];

        foreach ($this->spec['paths'] as $path => $methods) {
            foreach (array_diff_key($methods, ['parameters' => 1]) as $method => $operation) {
                $operations[strtoupper($method) . ' ' . $path] = $operation;
            }
        }

        return $operations;
    }

    /** @return string What is wrong, or an empty string */
    public function problem(string $method, string $path, Browser $response): string
    {
        $path = strtok($path, '?');
        $name = '';

        foreach (array_keys($this->operations()) as $candidate) {
            [$verb, $template] = explode(' ', $candidate, 2);

            // A fixed path such as /driver/trips wins over one with a variable.
            if ($verb === $method && preg_match('~^' . preg_replace('~\{\w+\}~', '[^/]+', $template) . '$~', $path) && ($name === '' || !str_contains($template, '{'))) {
                $name = $candidate;
            }
        }

        if ($name === '') {
            return "{$method} {$path} is not in openapi.yaml";
        }

        [, $template] = explode(' ', $name, 2);
        $responses = $this->operations()[$name]['responses'];
        $status = (string) $response->status;
        $pointer = [$template, strtolower($method), 'responses', null];

        foreach ([$status, $status[0] . 'XX'] as $key) {
            if (isset($responses[$key])) {
                $pointer[3] = $key;
                break;
            }
        }

        // Unexpected errors share one format on every route.
        $isProblem = $response->status >= 400;

        if ($pointer[3] === null && !$isProblem) {
            return "{$name} has no response {$status}";
        }

        $type = $isProblem ? 'application/problem+json' : 'application/json';

        if (strtok($response->headers['content-type'] ?? '', ';') !== $type) {
            return "{$name} {$status} has the type " . ($response->headers['content-type'] ?? 'none') . ', not ' . $type;
        }

        foreach (['x-kaar-api-version' => 'v1', 'cache-control' => 'no-store', 'x-content-type-options' => 'nosniff'] as $header => $value) {
            if (($response->headers[$header] ?? '') !== $value) {
                return "{$name} {$status} has a wrong {$header} header";
            }
        }

        $body = json_decode($response->body);

        if (($body->meta->requestId ?? '') === '' || $body->meta->requestId !== ($response->headers['x-request-id'] ?? '')) {
            return "{$name} {$status} has different request ids in its header and body";
        }

        if ($isProblem) {
            $schema = '#/components/schemas/Problem';
        } else {
            $parts = array_map(static fn (string $part): string => rawurlencode(strtr($part, ['~' => '~0', '/' => '~1'])), [...$pointer, 'content', $type, 'schema']);
            $schema = '#/paths/' . implode('/', $parts);
        }

        $result = $this->validator->validate($body, self::ID . $schema);

        if (!$result->isValid()) {
            return "{$name} {$status}: " . json_encode((new ErrorFormatter())->format($result->error()), JSON_UNESCAPED_SLASHES);
        }

        if ($isProblem && $body->status !== $response->status) {
            return "{$name} {$status} says {$body->status} in its body";
        }

        $isProblem || $this->succeeded[$name] = true;

        return '';
    }

    /** @return list<string> */
    public function untested(): array
    {
        return array_values(array_diff(array_keys($this->operations()), array_keys($this->succeeded)));
    }
}
