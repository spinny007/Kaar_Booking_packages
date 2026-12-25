<?php

declare(strict_types=1);

namespace KaarBooking\Tests\E2e;

/** A small cookie-keeping HTTP client, so the test uses the same pages and forms as a person. */
final class Browser
{
    public int $status = 0;
    public string $body = '';
    public string $url = '';
    /** @var array<string, string> */
    public array $headers = [];
    private \CurlHandle $curl;

    public function __construct(private readonly string $base)
    {
        $this->curl = curl_init();
        curl_setopt_array($this->curl, [CURLOPT_COOKIEFILE => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 60, CURLOPT_USERAGENT => 'kaar-e2e']);
    }

    public function get(string $path): self
    {
        return $this->send('GET', $path);
    }

    /** @param array<string, mixed> $fields */
    public function post(string $path, array $fields): self
    {
        return $this->send('POST', $path, http_build_query($fields));
    }

    /** @param array<string, mixed> $fields */
    public function upload(string $path, array $fields): self
    {
        return $this->send('POST', $path, $fields);
    }

    /** @param list<string> $headers */
    public function json(string $method, string $path, array|string $data = '', array $headers = []): self
    {
        return $this->send($method, $path, is_array($data) ? json_encode($data, JSON_THROW_ON_ERROR) : $data, ['Content-Type: application/json', ...(preg_grep('/^Accept:/', $headers) ? [] : ['Accept: application/json']), ...$headers]);
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        return json_decode($this->body, true) ?: [];
    }

    /** The Joomla form token on the current page. */
    public function token(): string
    {
        return preg_match('/name="([0-9a-f]{32})" value="1"/', $this->body, $match) ? $match[1] : throw new \RuntimeException('No form token on ' . $this->url . ' (HTTP ' . $this->status . ")\n" . $this->text());
    }

    public function text(): string
    {
        $html = preg_replace('~<(script|style|head)\b.*?</\1>~s', ' ', $this->body);

        return trim(html_entity_decode(preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', $html))), ENT_QUOTES));
    }

    /** @param list<string> $headers */
    private function send(string $method, string $path, string|array $body = '', array $headers = []): self
    {
        $this->headers = [];
        $url = str_starts_with($path, 'http') ? $path : $this->base . $path;
        curl_setopt_array($this->curl, [
            CURLOPT_URL => $url,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADERFUNCTION => function ($curl, string $line): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $this->headers[strtolower($name)] = trim($value);
                } elseif (str_starts_with($line, 'HTTP/')) {
                    $this->headers = [];
                }

                return strlen($line);
            },
        ]);

        if ($method === 'GET') {
            curl_setopt($this->curl, CURLOPT_HTTPGET, true);
        } else {
            curl_setopt($this->curl, CURLOPT_POST, true);
            curl_setopt($this->curl, CURLOPT_POSTFIELDS, $body);
        }

        // Naming the method for GET or POST would repeat it after a redirect.
        curl_setopt($this->curl, CURLOPT_CUSTOMREQUEST, in_array($method, ['GET', 'POST'], true) ? null : $method);

        $result = curl_exec($this->curl);

        if ($result === false) {
            throw new \RuntimeException($method . ' ' . $url . ': ' . curl_error($this->curl));
        }

        $this->body = (string) $result;
        $this->status = curl_getinfo($this->curl, CURLINFO_RESPONSE_CODE);
        $this->url = curl_getinfo($this->curl, CURLINFO_EFFECTIVE_URL);

        return $this;
    }
}
