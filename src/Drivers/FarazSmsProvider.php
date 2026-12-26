<?php

namespace SmsService\Drivers;

use Exception;
use SmsService\contracts\SmsDriversAbstraction;
use SmsService\Enums\SmsStatus;

class FarazSmsProvider extends SmsDriversAbstraction
{
    private const BASE_URL = 'https://api.farazsms.com';

    /**
     * Optional HTTP handler used by tests: fn(string $url, array $headers, array $payload): array{http_code:int, body:string}
     *
     * @var callable|null
     */
    private $httpHandler = null;

    public function setHttpHandler(?callable $handler): void
    {
        $this->httpHandler = $handler;
    }

    public function sendOtp(): static
    {
        try {
            $payload = [
                'code' => (string) $this->template,
                'attributes' => $this->patternAttributes(),
                'recipient' => $this->receptor,
                'line_number' => (string) $this->param('line-number'),
                'number_format' => 'english',
            ];
            $this->dispatch('/ws/v1/sms/pattern', $payload, 3009);
        } catch (Exception $exception) {
            $this->setSendStatus(SmsStatus::Failed);
            $this->sendErrorText = $exception->getMessage();
            $this->userShowedError = __('sms.verification_sms_send_fail', ['num' => 3010]);
        }

        return $this;
    }

    public function sendText(): static
    {
        try {
            $payload = [
                'text' => (string) $this->message,
                'recipients' => [$this->receptor],
                'line_number' => (string) $this->param('line-number'),
                'number_format' => 'english',
            ];
            $this->dispatch('/ws/v1/sms/simple', $payload, 3011);
        } catch (Exception $exception) {
            $this->setSendStatus(SmsStatus::Failed);
            $this->sendErrorText = $exception->getMessage();
            $this->userShowedError = __('sms.verification_sms_send_fail', ['num' => 3012]);
        }

        return $this;
    }

    /**
     * @return array<string, string>
     */
    private function patternAttributes(): array
    {
        $values = [$this->token, $this->token2, $this->token3];
        $names = $this->param('attributes');
        if (!is_array($names) || $names === []) {
            $names = ['var1', 'var2', 'var3'];
        }

        $attributes = [];
        foreach (array_values($names) as $index => $name) {
            if (!isset($values[$index]) || $values[$index] === null || $values[$index] === '') {
                continue;
            }
            $attributes[(string) $name] = (string) $values[$index];
        }

        return $attributes;
    }

    private function dispatch(string $path, array $payload, int $errorNumber): void
    {
        $response = $this->postJson(self::BASE_URL . $path, $payload);
        $httpCode = (int) ($response['http_code'] ?? 0);
        $body = (string) ($response['body'] ?? '');
        $decoded = json_decode($body, true);

        if ($httpCode >= 200 && $httpCode < 300 && is_array($decoded) && ($decoded['status'] ?? null) === 'success') {
            $this->setSendStatus(SmsStatus::Sent);
            if (isset($decoded['data']['id'])) {
                $this->setRefId(strval($decoded['data']['id']));
            }
            return;
        }

        $this->setSendStatus(SmsStatus::Failed);
        if (is_array($decoded) && isset($decoded['message']) && $decoded['message'] !== '') {
            $this->sendErrorText = is_string($decoded['message'])
                ? $decoded['message']
                : json_encode($decoded['message']);
        } else {
            $this->sendErrorText = $body !== '' ? $body : 'Faraz SMS request failed';
        }
        $this->userShowedError = __('sms.verification_sms_send_fail', ['num' => $errorNumber]);
    }

    /**
     * @return array{http_code:int, body:string}
     */
    private function postJson(string $url, array $payload): array
    {
        $headers = [
            'Api-Key: ' . (string) $this->param('api-key'),
            'Content-Type: application/json',
            'Accept: application/json',
        ];

        if (is_callable($this->httpHandler)) {
            return ($this->httpHandler)($url, $headers, $payload);
        }

        $curl = curl_init($url);
        if ($curl === false) {
            throw new Exception('Unable to initialize Faraz SMS HTTP client');
        }

        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
        ]);

        $body = curl_exec($curl);
        $httpCode = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);

        if ($body === false) {
            throw new Exception($error !== '' ? $error : 'Faraz SMS HTTP request failed');
        }

        return [
            'http_code' => $httpCode,
            'body' => (string) $body,
        ];
    }

    private function param(string $key, mixed $default = null): mixed
    {
        $params = $this->provider->params ?? [];
        if (is_array($params) || $params instanceof \ArrayAccess) {
            return $params[$key] ?? $default;
        }
        if (is_object($params)) {
            return $params->{$key} ?? $default;
        }

        return $default;
    }
}
