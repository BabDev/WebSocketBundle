<?php declare(strict_types=1);

namespace BabDev\WebSocketBundle\Tests\DependencyInjection;

use BabDev\WebSocket\Server\Server;
use BabDev\WebSocketBundle\DependencyInjection\Configuration;
use BabDev\WebSocketBundle\DependencyInjection\Factory\Authentication\SessionAuthenticationProviderFactory;
use Matthias\SymfonyConfigTest\PhpUnit\ConfigurationTestCaseTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RequiresClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\Config\Definition\Dumper\JsonSchemaDumper;

final class ConfigurationTest extends TestCase
{
    use ConfigurationTestCaseTrait;

    protected function getConfiguration(): ConfigurationInterface
    {
        return new Configuration([new SessionAuthenticationProviderFactory()]);
    }

    public function testConfigurationIsValidWithNoUserConfiguration(): void
    {
        $this->assertConfigurationIsValid([[]]);
    }

    public function testConfigurationIsValidWithServerConfiguration(): void
    {
        $this->assertProcessedConfigurationEquals(
            [
                [
                    'server' => ['identity' => Server::VERSION, 'max_http_request_size' => 1024, 'request_timeout' => 5, 'write_buffer_limit' => 2048, 'shutdown_timeout' => 1.5, 'max_message_payload_size' => 1048576, 'max_frame_payload_size' => 65536, 'max_prefixes' => 25, 'strict_sub_protocol_check' => false, 'uri' => 'tcp://127.0.0.1:8080', 'context' => ['tls' => ['verify_peer' => false]], 'allowed_origins' => ['example.com'], 'blocked_ip_addresses' => ['192.168.1.1'], 'trusted_proxies' => ['10.0.0.1'], 'trusted_headers' => ['forwarded'], 'keepalive' => 60, 'close_handshake_timeout' => 2.5, 'periodic' => ['dbal' => ['connections' => ['database_connection'], 'interval' => 60]], 'router' => ['resource' => '%kernel.project_dir%/config/websocket_router.php'], 'session' => ['handler_service_id' => 'session.handler.test']],
                ],
            ],
            [
                'server' => ['identity' => Server::VERSION, 'max_http_request_size' => 1024, 'request_timeout' => 5, 'write_buffer_limit' => 2048, 'shutdown_timeout' => 1.5, 'max_message_payload_size' => 1048576, 'max_frame_payload_size' => 65536, 'max_prefixes' => 25, 'strict_sub_protocol_check' => false, 'uri' => 'tcp://127.0.0.1:8080', 'context' => ['tls' => ['verify_peer' => false]], 'allowed_origins' => ['example.com'], 'blocked_ip_addresses' => ['192.168.1.1'], 'trusted_proxies' => ['10.0.0.1'], 'trusted_headers' => ['forwarded'], 'keepalive' => 60, 'close_handshake_timeout' => 2.5, 'periodic' => ['dbal' => ['connections' => ['database_connection'], 'interval' => 60]], 'router' => ['resource' => '%kernel.project_dir%/config/websocket_router.php'], 'session' => ['handler_service_id' => 'session.handler.test']],
                'authentication' => [],
            ],
        );
    }

    public function testConfigurationIsValidWithEmptyStringAsIdentity(): void
    {
        $this->assertConfigurationIsValid([['server' => ['identity' => '', 'uri' => 'tcp://127.0.0.1:8080']]]);
    }

    public function testConfigurationIsInvalidWithNonStringIdentity(): void
    {
        $this->assertPartialConfigurationIsInvalid(
            [['server' => ['identity' => 123]]],
            'server.identity',
            'Invalid type for path "babdev_websocket.server.identity". Expected "string", but got "int".',
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validAllowedOrigins(): iterable
    {
        yield 'full origin' => ['https://example.com'];
        yield 'full origin with port' => ['http://localhost:8080'];
        yield 'host' => ['example.com'];
    }

    #[DataProvider('validAllowedOrigins')]
    public function testConfigurationIsValidWithAllowedOrigin(string $origin): void
    {
        $this->assertConfigurationIsValid([['server' => ['allowed_origins' => [$origin]]]], 'server.allowed_origins');
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function invalidAllowedOrigins(): iterable
    {
        yield 'host with port' => ['localhost:8080', 'Invalid configuration for path "babdev_websocket.server.allowed_origins.0": The allowed origin "localhost:8080" is not a valid host'];
        yield 'origin with path' => ['https://example.com/path', 'Invalid configuration for path "babdev_websocket.server.allowed_origins.0": The allowed origin "https://example.com/path" is not a valid origin.'];
        yield 'non-string value' => [8080, 'Invalid type for path "babdev_websocket.server.allowed_origins.0". Expected "string", but got "int".'];
    }

    #[DataProvider('invalidAllowedOrigins')]
    public function testConfigurationIsInvalidWithAllowedOrigin(mixed $origin, string $expectedMessage): void
    {
        $this->assertPartialConfigurationIsInvalid(
            [['server' => ['allowed_origins' => [$origin]]]],
            'server.allowed_origins',
            $expectedMessage,
        );
    }

    public function testConfigurationIsValidWithTrustedProxiesAsAString(): void
    {
        $this->assertProcessedConfigurationEquals(
            [
                ['server' => ['trusted_proxies' => '127.0.0.1,REMOTE_ADDR']],
            ],
            [
                'server' => ['trusted_proxies' => ['127.0.0.1,REMOTE_ADDR']],
            ],
            'server.trusted_proxies',
        );
    }

    public function testConfigurationIsValidWithTrustedHeadersAsAString(): void
    {
        $this->assertProcessedConfigurationEquals(
            [
                ['server' => ['trusted_headers' => 'forwarded,x-forwarded-for']],
            ],
            [
                'server' => ['trusted_headers' => ['forwarded,x-forwarded-for']],
            ],
            'server.trusted_headers',
        );
    }

    public function testTheXForwardedForHeaderIsTrustedByDefault(): void
    {
        $this->assertProcessedConfigurationEquals(
            [
                [],
            ],
            [
                'server' => ['trusted_headers' => ['x-forwarded-for']],
            ],
            'server.trusted_headers',
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int|float|null}>
     */
    public static function validRequestTimeouts(): iterable
    {
        yield 'default' => [[], 10.0];
        yield 'float' => [['request_timeout' => 2.5], 2.5];
        yield 'integer' => [['request_timeout' => 5], 5];
        yield 'disabled' => [['request_timeout' => null], null];
    }

    /**
     * @param array<string, mixed> $serverConfig
     */
    #[DataProvider('validRequestTimeouts')]
    public function testConfigurationIsValidWithRequestTimeout(array $serverConfig, int|float|null $expectedTimeout): void
    {
        $this->assertProcessedConfigurationEquals(
            [['server' => $serverConfig]],
            ['server' => ['request_timeout' => $expectedTimeout]],
            'server.request_timeout',
        );
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function invalidRequestTimeouts(): iterable
    {
        yield 'zero' => [0, 'The value 0 is too small for path "babdev_websocket.server.request_timeout". Should be greater than 0'];
        yield 'negative' => [-1.5, 'The value -1.5 is too small for path "babdev_websocket.server.request_timeout". Should be greater than 0'];
        yield 'string' => ['10 seconds', 'Invalid type for path "babdev_websocket.server.request_timeout". Expected "float", but got "string".'];
    }

    #[DataProvider('invalidRequestTimeouts')]
    public function testConfigurationIsInvalidWithRequestTimeout(mixed $timeout, string $expectedMessage): void
    {
        $this->assertPartialConfigurationIsInvalid(
            [['server' => ['request_timeout' => $timeout]]],
            'server.request_timeout',
            $expectedMessage,
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int|float|null}>
     */
    public static function validCloseHandshakeTimeouts(): iterable
    {
        yield 'default' => [[], null];
        yield 'float' => [['close_handshake_timeout' => 2.5], 2.5];
        yield 'integer' => [['close_handshake_timeout' => 2], 2];
        yield 'disabled' => [['close_handshake_timeout' => null], null];
    }

    /**
     * @param array<string, mixed> $serverConfig
     */
    #[DataProvider('validCloseHandshakeTimeouts')]
    public function testConfigurationIsValidWithCloseHandshakeTimeout(array $serverConfig, int|float|null $expectedTimeout): void
    {
        $this->assertProcessedConfigurationEquals(
            [['server' => $serverConfig]],
            ['server' => ['close_handshake_timeout' => $expectedTimeout]],
            'server.close_handshake_timeout',
        );
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function invalidCloseHandshakeTimeouts(): iterable
    {
        yield 'zero' => [0, 'The value 0 is too small for path "babdev_websocket.server.close_handshake_timeout". Should be greater than 0'];
        yield 'negative' => [-1.5, 'The value -1.5 is too small for path "babdev_websocket.server.close_handshake_timeout". Should be greater than 0'];
        yield 'string' => ['2 seconds', 'Invalid type for path "babdev_websocket.server.close_handshake_timeout". Expected "float", but got "string".'];
    }

    #[DataProvider('invalidCloseHandshakeTimeouts')]
    public function testConfigurationIsInvalidWithCloseHandshakeTimeout(mixed $timeout, string $expectedMessage): void
    {
        $this->assertPartialConfigurationIsInvalid(
            [['server' => ['close_handshake_timeout' => $timeout]]],
            'server.close_handshake_timeout',
            $expectedMessage,
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int|null}>
     */
    public static function validWriteBufferLimits(): iterable
    {
        yield 'default' => [[], 1_048_576];
        yield 'custom limit' => [['write_buffer_limit' => 512], 512];
        yield 'disabled' => [['write_buffer_limit' => null], null];
    }

    /**
     * @param array<string, mixed> $serverConfig
     */
    #[DataProvider('validWriteBufferLimits')]
    public function testConfigurationIsValidWithWriteBufferLimit(array $serverConfig, ?int $expectedLimit): void
    {
        $this->assertProcessedConfigurationEquals(
            [['server' => $serverConfig]],
            ['server' => ['write_buffer_limit' => $expectedLimit]],
            'server.write_buffer_limit',
        );
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function invalidWriteBufferLimits(): iterable
    {
        yield 'zero' => [0, 'The value 0 is too small for path "babdev_websocket.server.write_buffer_limit". Should be greater than or equal to 1'];
        yield 'string' => ['1 MiB', 'Invalid type for path "babdev_websocket.server.write_buffer_limit". Expected "int", but got "string".'];
    }

    #[DataProvider('invalidWriteBufferLimits')]
    public function testConfigurationIsInvalidWithWriteBufferLimit(mixed $limit, string $expectedMessage): void
    {
        $this->assertPartialConfigurationIsInvalid(
            [['server' => ['write_buffer_limit' => $limit]]],
            'server.write_buffer_limit',
            $expectedMessage,
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>, int|float|null}>
     */
    public static function validShutdownTimeouts(): iterable
    {
        yield 'default' => [[], 5.0];
        yield 'close connections immediately' => [['shutdown_timeout' => 0], 0];
        yield 'disabled' => [['shutdown_timeout' => null], null];
    }

    /**
     * @param array<string, mixed> $serverConfig
     */
    #[DataProvider('validShutdownTimeouts')]
    public function testConfigurationIsValidWithShutdownTimeout(array $serverConfig, int|float|null $expectedTimeout): void
    {
        $this->assertProcessedConfigurationEquals(
            [['server' => $serverConfig]],
            ['server' => ['shutdown_timeout' => $expectedTimeout]],
            'server.shutdown_timeout',
        );
    }

    public function testConfigurationIsInvalidWithNegativeShutdownTimeout(): void
    {
        $this->assertPartialConfigurationIsInvalid(
            [['server' => ['shutdown_timeout' => -1]]],
            'server.shutdown_timeout',
            'The value -1 is too small for path "babdev_websocket.server.shutdown_timeout". Should be greater than or equal to 0',
        );
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, int|null}>
     */
    public static function validPayloadSizes(): iterable
    {
        foreach (['max_message_payload_size', 'max_frame_payload_size'] as $option) {
            yield "{$option} default" => [$option, [], null];
            yield "{$option} limited" => [$option, [$option => 65_536], 65_536];
            yield "{$option} unlimited" => [$option, [$option => 0], 0];
        }
    }

    /**
     * @param array<string, mixed> $serverConfig
     */
    #[DataProvider('validPayloadSizes')]
    public function testConfigurationIsValidWithPayloadSize(string $option, array $serverConfig, ?int $expectedSize): void
    {
        $this->assertProcessedConfigurationEquals(
            [['server' => $serverConfig]],
            ['server' => [$option => $expectedSize]],
            "server.{$option}",
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function payloadSizeOptions(): iterable
    {
        yield 'max_message_payload_size' => ['max_message_payload_size'];
        yield 'max_frame_payload_size' => ['max_frame_payload_size'];
    }

    #[DataProvider('payloadSizeOptions')]
    public function testConfigurationIsInvalidWithNegativePayloadSize(string $option): void
    {
        $this->assertPartialConfigurationIsInvalid(
            [['server' => [$option => -1]]],
            "server.{$option}",
            "The value -1 is too small for path \"babdev_websocket.server.{$option}\". Should be greater than or equal to 0",
        );
    }

    public function testConfigurationIsValidWithDefaultMaxPrefixes(): void
    {
        $this->assertProcessedConfigurationEquals(
            [[]],
            ['server' => ['max_prefixes' => 100]],
            'server.max_prefixes',
        );
    }

    public function testConfigurationIsInvalidWithZeroMaxPrefixes(): void
    {
        $this->assertPartialConfigurationIsInvalid(
            [['server' => ['max_prefixes' => 0]]],
            'server.max_prefixes',
            'The value 0 is too small for path "babdev_websocket.server.max_prefixes". Should be greater than or equal to 1',
        );
    }

    public function testTheSubProtocolCheckIsStrictByDefault(): void
    {
        $this->assertProcessedConfigurationEquals(
            [[]],
            ['server' => ['strict_sub_protocol_check' => true]],
            'server.strict_sub_protocol_check',
        );
    }

    public function testTheSessionAuthenticationProviderRequiresTheSessionToBeConfigured(): void
    {
        $this->assertConfigurationIsInvalid(
            [
                [
                    'authentication' => ['providers' => ['session' => ['firewalls' => 'main']]],
                    'server' => ['uri' => 'tcp://127.0.0.1:8080', 'router' => ['resource' => '%kernel.project_dir%/config/websocket_router.php']],
                ],
            ],
            'Invalid configuration for path "babdev_websocket": The session authentication provider requires one of the "server.session" options to be configured so the websocket server can read the session.',
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function sessionOptions(): iterable
    {
        yield 'session factory' => ['factory_service_id'];
        yield 'session storage factory' => ['storage_factory_service_id'];
        yield 'session handler' => ['handler_service_id'];
    }

    #[DataProvider('sessionOptions')]
    public function testTheSessionAuthenticationProviderCanBeUsedWithAConfiguredSession(string $sessionOption): void
    {
        $this->assertConfigurationIsValid(
            [
                [
                    'authentication' => ['providers' => ['session' => ['firewalls' => 'main']]],
                    'server' => ['uri' => 'tcp://127.0.0.1:8080', 'router' => ['resource' => '%kernel.project_dir%/config/websocket_router.php'], 'session' => [$sessionOption => 'session.service.test']],
                ],
            ],
        );
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function validBlockedIpAddresses(): iterable
    {
        yield 'IPv4 address' => ['192.168.1.1'];
        yield 'IPv4 range' => ['192.168.1.0/24'];
        yield 'IPv6 address' => ['2001:db8::1'];
        yield 'IPv6 range' => ['2001:db8::/32'];
    }

    #[DataProvider('validBlockedIpAddresses')]
    public function testConfigurationIsValidWithBlockedIpAddress(string $address): void
    {
        $this->assertConfigurationIsValid([['server' => ['blocked_ip_addresses' => [$address]]]], 'server.blocked_ip_addresses');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidBlockedIpAddresses(): iterable
    {
        yield 'hostname' => ['example.com'];
        yield 'IPv4 netmask too large' => ['192.168.1.0/33'];
        yield 'IPv6 netmask too large' => ['2001:db8::/129'];
        yield 'non-numeric netmask' => ['192.168.1.0/abc'];
    }

    #[DataProvider('invalidBlockedIpAddresses')]
    public function testConfigurationIsInvalidWithBlockedIpAddress(string $address): void
    {
        $this->assertPartialConfigurationIsInvalid(
            [['server' => ['blocked_ip_addresses' => [$address]]]],
            'server.blocked_ip_addresses',
            \sprintf('Invalid configuration for path "babdev_websocket.server.blocked_ip_addresses.0": The blocked IP address "%s" is not a valid IP address or CIDR range.', $address),
        );
    }

    public function testConfigurationIsInvalidWithNonArrayContext(): void
    {
        $this->assertPartialConfigurationIsInvalid(
            [['server' => ['context' => 'tls']]],
            'server.context',
            'Invalid configuration for path "babdev_websocket.server.context": The stream context options must be an array, "tls" given.',
        );
    }

    public function testConfigurationIsInvalidWithNegativeRequestSize(): void
    {
        $this->assertPartialConfigurationIsInvalid(
            [['server' => ['max_http_request_size' => -1]]],
            'server.max_http_request_size',
            'The value -1 is too small for path "babdev_websocket.server.max_http_request_size". Should be greater than or equal to 1',
        );
    }

    public function testKeepaliveIsDisabledByDefault(): void
    {
        $this->assertProcessedConfigurationEquals(
            [[]],
            ['server' => ['keepalive' => null]],
            'server.keepalive',
        );
    }

    /**
     * @return iterable<string, array{mixed, string}>
     */
    public static function invalidKeepaliveIntervals(): iterable
    {
        yield 'zero' => [0, 'The value 0 is too small for path "babdev_websocket.server.keepalive". Should be greater than or equal to 1'];
        yield 'removed array format' => [['enabled' => true, 'interval' => 60], 'Invalid type for path "babdev_websocket.server.keepalive". Expected "int", but got "array".'];
    }

    #[DataProvider('invalidKeepaliveIntervals')]
    public function testConfigurationIsInvalidWithKeepaliveInterval(mixed $keepalive, string $expectedMessage): void
    {
        $this->assertPartialConfigurationIsInvalid(
            [['server' => ['keepalive' => $keepalive]]],
            'server.keepalive',
            $expectedMessage,
        );
    }

    public function testConfigurationIsInvalidWithPeriodicDbalInterval(): void
    {
        $this->assertPartialConfigurationIsInvalid(
            [['server' => ['periodic' => ['dbal' => ['interval' => -1]]]]],
            'server.periodic.dbal.interval',
            'The value -1 is too small for path "babdev_websocket.server.periodic.dbal.interval". Should be greater than or equal to 1',
        );
    }

    public function testConfigurationIsInvalidWithMultipleSessionServiceOptions(): void
    {
        $this->assertPartialConfigurationIsInvalid(
            [['server' => ['session' => ['factory_service_id' => 'session.factory.test', 'handler_service_id' => 'session.handler.test']]]],
            'server.session',
            'Invalid configuration for path "babdev_websocket.server.session": You must only set one session service option',
        );
    }

    public function testConfigurationIsInvalidWithSessionAuthenticationProviderWithInvalidFirewallType(): void
    {
        $this->assertPartialConfigurationIsInvalid(
            [['authentication' => ['providers' => ['session' => ['firewalls' => true]]]]],
            'authentication.providers.session.firewalls',
            'Invalid configuration for path "babdev_websocket.authentication.providers.session.firewalls": The firewalls node must be an array, a string, or null',
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function nullableServerOptions(): iterable
    {
        yield 'request_timeout' => ['request_timeout', 'number_null'];
        yield 'write_buffer_limit' => ['write_buffer_limit', 'integer_null'];
        yield 'shutdown_timeout' => ['shutdown_timeout', 'number_null'];
        yield 'max_message_payload_size' => ['max_message_payload_size', 'integer_null'];
        yield 'max_frame_payload_size' => ['max_frame_payload_size', 'integer_null'];
        yield 'keepalive' => ['keepalive', 'integer_null'];
        yield 'close_handshake_timeout' => ['close_handshake_timeout', 'number_null'];
    }

    #[DataProvider('nullableServerOptions')]
    #[RequiresClass(JsonSchemaDumper::class)]
    public function testTheJsonSchemaAllowsNullForNullableOptions(string $option, string $expectedType): void
    {
        /** @var array{properties: array{server: array{properties: array<string, array{'$ref': string}>}}} $schema */
        $schema = new JsonSchemaDumper()->dump($this->getConfiguration()->getConfigTreeBuilder()->buildTree());

        self::assertSame('#/$defs/types/'.$expectedType, $schema['properties']['server']['properties'][$option]['$ref']);
    }
}
