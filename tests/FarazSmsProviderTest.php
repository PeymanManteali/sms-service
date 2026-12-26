<?php

/**
 * Standalone unit tests for FarazSmsProvider.
 *
 * Run: php tests/FarazSmsProviderTest.php
 */

declare(strict_types=1);

namespace {
    if (!function_exists('__')) {
        function __(string $key, array $replace = []): string
        {
            $suffix = $replace === [] ? '' : ' ' . json_encode($replace);
            return $key . $suffix;
        }
    }
}

namespace SmsService\Tests {

    use SmsService\Drivers\FarazSmsProvider;
    use SmsService\Enums\SmsStatus;

    spl_autoload_register(static function (string $class): void {
        $prefix = 'SmsService\\';
        if (!str_starts_with($class, $prefix) && !str_starts_with(strtolower($class), 'smsservice\\')) {
            return;
        }
        $relative = substr($class, strlen($prefix));
        $path = __DIR__ . '/../src/' . str_replace('\\', '/', $relative) . '.php';
        if (is_file($path)) {
            require_once $path;
        }
    });

    require_once __DIR__ . '/../src/contracts/SmsDriversInterface.php';
    require_once __DIR__ . '/../src/contracts/SmsDriversAbstraction.php';
    require_once __DIR__ . '/../src/Enums/Interfaces/GetValueInterface.php';
    require_once __DIR__ . '/../src/Enums/Attributes/TranslateKey.php';
    require_once __DIR__ . '/../src/Enums/Concerns/GetsAttributes.php';
    require_once __DIR__ . '/../src/Enums/SmsStatus.php';
    require_once __DIR__ . '/../src/Drivers/FarazSmsProvider.php';

    final class FarazSmsProviderTest
    {
        private int $passed = 0;
        private int $failed = 0;

        public function run(): int
        {
            $this->testSendTextPostsSimpleSms();
            $this->testSendOtpPostsPatternSms();
            $this->testSendOtpMapsCustomAttributeNames();
            $this->testApiErrorMarksFailed();
            $this->testHttpFailureMarksFailed();
            $this->testTransportExceptionMarksFailed();
            $this->testConfigRegistersFarazSmsDriver();

            echo PHP_EOL . "Passed: {$this->passed}, Failed: {$this->failed}" . PHP_EOL;
            return $this->failed === 0 ? 0 : 1;
        }

        private function testSendTextPostsSimpleSms(): void
        {
            $captured = [];
            $driver = $this->makeDriver(function (string $url, array $headers, array $payload) use (&$captured) {
                $captured = compact('url', 'headers', 'payload');
                return [
                    'http_code' => 200,
                    'body' => json_encode([
                        'status' => 'success',
                        'message' => '',
                        'data' => ['id' => 6976329, 'type' => 'simple', 'status' => 'in-queue'],
                    ]),
                ];
            });
            $driver->setReceptor('09120000000');
            $driver->setMessage('hello from faraz');
            $driver->sendText();

            $this->assertSame('https://api.farazsms.com/ws/v1/sms/simple', $captured['url'] ?? null, 'simple SMS URL');
            $this->assertTrue($this->hasHeader($captured['headers'] ?? [], 'Api-Key: test-api-key'), 'Api-Key header');
            $this->assertTrue($this->hasHeader($captured['headers'] ?? [], 'Content-Type: application/json'), 'Content-Type header');
            $this->assertTrue($this->hasHeader($captured['headers'] ?? [], 'Accept: application/json'), 'Accept header');
            $this->assertSame([
                'text' => 'hello from faraz',
                'recipients' => ['09120000000'],
                'line_number' => '3000505',
                'number_format' => 'english',
            ], $captured['payload'] ?? null, 'simple SMS payload');
            $this->assertSame(SmsStatus::Sent->value, $driver->sendStatus, 'simple SMS status');
            $this->assertSame('6976329', $driver->getRefId(), 'simple SMS ref id');
        }

        private function testSendOtpPostsPatternSms(): void
        {
            $captured = [];
            $driver = $this->makeDriver(function (string $url, array $headers, array $payload) use (&$captured) {
                $captured = compact('url', 'headers', 'payload');
                return [
                    'http_code' => 200,
                    'body' => json_encode([
                        'status' => 'success',
                        'message' => '',
                        'data' => ['id' => 42, 'type' => 'pattern', 'status' => 'in-queue'],
                    ]),
                ];
            });
            $driver->setReceptor('09120000000');
            $driver->setToken(['123456', 'MyApp']);
            $driver->sendOtp();

            $this->assertSame('https://api.farazsms.com/ws/v1/sms/pattern', $captured['url'] ?? null, 'pattern SMS URL');
            $this->assertSame([
                'code' => 'pattern-code',
                'attributes' => ['var1' => '123456', 'var2' => 'MyApp'],
                'recipient' => '09120000000',
                'line_number' => '3000505',
                'number_format' => 'english',
            ], $captured['payload'] ?? null, 'pattern SMS payload');
            $this->assertSame(SmsStatus::Sent->value, $driver->sendStatus, 'pattern SMS status');
            $this->assertSame('42', $driver->getRefId(), 'pattern SMS ref id');
        }

        private function testSendOtpMapsCustomAttributeNames(): void
        {
            $captured = [];
            $driver = $this->makeDriver(function (string $url, array $headers, array $payload) use (&$captured) {
                $captured = compact('url', 'headers', 'payload');
                return [
                    'http_code' => 200,
                    'body' => json_encode(['status' => 'success', 'message' => '', 'data' => ['id' => 7]]),
                ];
            }, ['attributes' => ['code', 'name']]);
            $driver->setReceptor('09120000000');
            $driver->setToken(['999111', 'Shop']);
            $driver->sendOtp();

            $this->assertSame(['code' => '999111', 'name' => 'Shop'], $captured['payload']['attributes'] ?? null, 'custom pattern attributes');
        }

        private function testApiErrorMarksFailed(): void
        {
            $driver = $this->makeDriver(function () {
                return [
                    'http_code' => 401,
                    'body' => json_encode(['status' => 'error', 'data' => null, 'message' => 'Unauthorized']),
                ];
            });
            $driver->setReceptor('09120000000');
            $driver->setMessage('hello');
            $driver->sendText();

            $this->assertSame(SmsStatus::Failed->value, $driver->sendStatus, 'API error status');
            $this->assertSame('Unauthorized', $driver->sendErrorText, 'API error message');
        }

        private function testHttpFailureMarksFailed(): void
        {
            $driver = $this->makeDriver(function () {
                return [
                    'http_code' => 500,
                    'body' => 'server error',
                ];
            });
            $driver->setReceptor('09120000000');
            $driver->setToken('123456');
            $driver->sendOtp();

            $this->assertSame(SmsStatus::Failed->value, $driver->sendStatus, 'HTTP 500 status');
            $this->assertSame('server error', $driver->sendErrorText, 'HTTP 500 body');
        }

        private function testTransportExceptionMarksFailed(): void
        {
            $driver = $this->makeDriver(function () {
                throw new \RuntimeException('connection timed out');
            });
            $driver->setReceptor('09120000000');
            $driver->setMessage('hello');
            $driver->sendText();

            $this->assertSame(SmsStatus::Failed->value, $driver->sendStatus, 'transport exception status');
            $this->assertSame('connection timed out', $driver->sendErrorText, 'transport exception message');
        }

        private function testConfigRegistersFarazSmsDriver(): void
        {
            $config = require __DIR__ . '/../src/config/sms.php';
            $this->assertSame(
                \SMSService\Drivers\FarazSmsProvider::class,
                $config['providers']['farazsms']['driver'] ?? null,
                'config driver class'
            );
            $this->assertSame(
                ['api-key', 'line-number', 'template-id'],
                $config['providers']['farazsms']['parameters'] ?? null,
                'config parameters'
            );
        }

        private function makeDriver(callable $handler, array $extraParams = []): FarazSmsProvider
        {
            $provider = (object) [
                'params' => array_merge([
                    'api-key' => 'test-api-key',
                    'line-number' => '3000505',
                    'template-id' => 'pattern-code',
                ], $extraParams),
            ];
            $driver = new FarazSmsProvider($provider);
            $driver->setHttpHandler($handler);
            return $driver;
        }

        private function hasHeader(array $headers, string $expected): bool
        {
            return in_array($expected, $headers, true);
        }

        private function assertSame(mixed $expected, mixed $actual, string $label): void
        {
            if ($expected === $actual) {
                $this->passed++;
                echo "PASS  {$label}" . PHP_EOL;
                return;
            }
            $this->failed++;
            echo "FAIL  {$label}" . PHP_EOL;
            echo '      expected: ' . var_export($expected, true) . PHP_EOL;
            echo '      actual:   ' . var_export($actual, true) . PHP_EOL;
        }

        private function assertTrue(bool $condition, string $label): void
        {
            $this->assertSame(true, $condition, $label);
        }
    }

    exit((new FarazSmsProviderTest())->run());
}
