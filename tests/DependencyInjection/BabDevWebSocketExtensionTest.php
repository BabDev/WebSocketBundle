<?php declare(strict_types=1);

namespace BabDev\WebSocketBundle\Tests\DependencyInjection;

use BabDev\WebSocketBundle\Authentication\Storage\Driver\StorageDriver;
use BabDev\WebSocketBundle\DependencyInjection\BabDevWebSocketExtension;
use BabDev\WebSocketBundle\DependencyInjection\Compiler\BuildMiddlewareStackCompilerPass;
use BabDev\WebSocketBundle\DependencyInjection\Factory\Authentication\SessionAuthenticationProviderFactory;
use Matthias\SymfonyDependencyInjectionTest\PhpUnit\AbstractExtensionTestCase;
use Matthias\SymfonyDependencyInjectionTest\PhpUnit\ContainerHasParameterConstraint;
use Matthias\SymfonyDependencyInjectionTest\PhpUnit\DefinitionHasMethodCallConstraint;
use PHPUnit\Framework\Attributes\RequiresClass;
use PHPUnit\Framework\Constraint\LogicalNot;
use React\EventLoop\LoopInterface;
use Symfony\Bundle\FrameworkBundle\CacheWarmer\RouterCacheWarmer as FrameworkRouterCacheWarmer;
use Symfony\Bundle\FrameworkBundle\Routing\Router as FrameworkRouter;
use Symfony\Component\DependencyInjection\Argument\IteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\MergeExtensionConfigurationPass;
use Symfony\Component\DependencyInjection\Compiler\RegisterEnvVarProcessorsPass;
use Symfony\Component\DependencyInjection\Compiler\ValidateEnvPlaceholdersPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\DependencyInjection\Reference;

final class BabDevWebSocketExtensionTest extends AbstractExtensionTestCase
{
    private const string ROUTING_COMPONENT_ROUTER = \Symfony\Component\Routing\DependencyInjection\Router::class;
    private const string ROUTING_COMPONENT_ROUTER_CACHE_WARMER = \Symfony\Component\Routing\CacheWarmer\RouterCacheWarmer::class;

    public function testContainerIsLoadedWithValidConfiguration(): void
    {
        $identity = 'BabDev-Websocket-Bundle/1.0';
        $maxRequestSize = 1024;
        $uri = 'tcp://127.0.0.1:8080';
        $context = [];
        $origins = ['example.com', 'example.net'];
        $blockedIps = ['192.168.1.1', '10.0.0.0/16'];
        $routerResource = '%kernel.project_dir%/config/websocket_router.php';

        $this->load([
            'server' => [
                'identity' => $identity,
                'max_http_request_size' => $maxRequestSize,
                'uri' => $uri,
                'context' => $context,
                'allowed_origins' => $origins,
                'blocked_ip_addresses' => $blockedIps,
                'router' => [
                    'resource' => $routerResource,
                ],
            ],
        ]);

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.command.run_websocket_server',
            4,
            $uri,
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.socket_server.factory.default',
            0,
            $context,
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.router',
            1,
            $routerResource,
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.request_parser',
            0,
            $maxRequestSize,
        );

        $this->assertContainerBuilderHasServiceDefinitionWithMethodCall(
            'babdev_websocket_server.server.server_middleware.parse_wamp_message',
            'setServerIdentity',
            [$identity],
        );

        $this->assertContainerBuilderHasServiceDefinitionWithMethodCall(
            'babdev_websocket_server.server.server_middleware.parse_wamp_message',
            'setMaxPrefixes',
            [100],
        );

        $this->assertContainerBuilderHasServiceDefinitionWithMethodCall(
            'babdev_websocket_server.server.server_middleware.establish_websocket_connection',
            'setStrictSubProtocolCheck',
            [true],
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.server_middleware.restrict_to_allowed_origins',
            1,
            $origins,
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.server_middleware.reject_blocked_ip_address',
            1,
            $blockedIps,
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.factory.default',
            2,
            new Reference('logger'),
        );

        $this->assertContainerBuilderHasServiceDefinitionWithTag(
            'babdev_websocket_server.server.factory.default',
            'monolog.logger',
            ['channel' => 'websocket'],
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.factory.default',
            3,
            1_048_576,
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.command.run_websocket_server',
            6,
            5.0,
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.server_middleware.establish_websocket_connection',
            2,
            null,
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.server_middleware.establish_websocket_connection',
            3,
            null,
        );

        $this->assertContainerBuilderHasServiceDefinitionWithMethodCall(
            'babdev_websocket_server.server.server_middleware.parse_http_request',
            'enableRequestTimeout',
            [new Reference(LoopInterface::class), 10.0],
        );

        self::assertThat($this->container->findDefinition('babdev_websocket_server.server.server_middleware.establish_websocket_connection'), new LogicalNot(new DefinitionHasMethodCallConstraint('enableKeepAlive')));
        self::assertThat($this->container->findDefinition('babdev_websocket_server.server.server_middleware.establish_websocket_connection'), new LogicalNot(new DefinitionHasMethodCallConstraint('enableCloseHandshakeTimeout')));
        $this->assertContainerBuilderHasAlias(StorageDriver::class, 'babdev_websocket_server.authentication.storage.driver.in_memory');
        $this->assertContainerBuilderNotHasService('babdev_websocket_server.periodic_manager.ping_doctrine_dbal_connections');
        $this->assertContainerBuilderNotHasService('babdev_websocket_server.server.server_middleware.initialize_session');
        $this->assertContainerBuilderNotHasService('babdev_websocket_server.server.server_middleware.resolve_forwarded_client_address');
        $this->assertContainerBuilderNotHasService('babdev_websocket_server.server.session.factory');
        $this->assertContainerBuilderNotHasService('babdev_websocket_server.server.session.storage.factory.read_only_native');
        self::assertThat($this->container, new LogicalNot(new ContainerHasParameterConstraint('babdev_websocket_server.ping_dbal_connections', null, false)));
    }

    #[RequiresClass(self::ROUTING_COMPONENT_ROUTER)]
    public function testContainerUsesTheRoutingComponentRouterClasses(): void
    {
        $this->load([
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
            ],
        ]);

        $this->assertContainerBuilderHasService('babdev_websocket_server.router', self::ROUTING_COMPONENT_ROUTER);
        $this->assertContainerBuilderHasService('babdev_websocket_server.router.cache_warmer.inner', self::ROUTING_COMPONENT_ROUTER_CACHE_WARMER);
    }

    public function testContainerUsesTheFrameworkBundleRouterClassesBeforeSymfony82(): void
    {
        if (class_exists(self::ROUTING_COMPONENT_ROUTER)) {
            self::markTestSkipped('The router classes are provided by the Routing component.');
        }

        $this->load([
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
            ],
        ]);

        $this->assertContainerBuilderHasService('babdev_websocket_server.router', FrameworkRouter::class);
        $this->assertContainerBuilderHasService('babdev_websocket_server.router.cache_warmer.inner', FrameworkRouterCacheWarmer::class);
    }

    public function testContainerIsLoadedWithTrustedProxies(): void
    {
        $this->load([
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'trusted_proxies' => '10.0.0.1,REMOTE_ADDR',
                'trusted_headers' => ['forwarded', 'x-forwarded-for'],
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
            ],
        ]);

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.server_middleware.resolve_forwarded_client_address',
            1,
            ['10.0.0.1,REMOTE_ADDR'],
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.server_middleware.resolve_forwarded_client_address',
            2,
            ['forwarded', 'x-forwarded-for'],
        );
    }

    public function testContainerIsLoadedWithKeepaliveEnabled(): void
    {
        $this->load([
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'keepalive' => 15,
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
            ],
        ]);

        $this->assertContainerBuilderHasServiceDefinitionWithMethodCall(
            'babdev_websocket_server.server.server_middleware.establish_websocket_connection',
            'enableKeepAlive',
            [new Reference(LoopInterface::class), 15],
        );
    }

    public function testContainerIsLoadedWithCloseHandshakeTimeoutEnabled(): void
    {
        $this->load([
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'close_handshake_timeout' => 2.5,
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
            ],
        ]);

        $this->assertContainerBuilderHasServiceDefinitionWithMethodCall(
            'babdev_websocket_server.server.server_middleware.establish_websocket_connection',
            'enableCloseHandshakeTimeout',
            [new Reference(LoopInterface::class), 2.5],
        );
    }

    public function testContainerIsLoadedWithDatabaseConnectionsToPing(): void
    {
        $this->load([
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'periodic' => [
                    'dbal' => [
                        'connections' => [
                            'database_connection',
                        ],
                        'interval' => 15,
                    ],
                ],
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
            ],
        ]);

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.periodic_manager.ping_doctrine_dbal_connections',
            1,
            15,
        );

        $this->assertContainerBuilderHasServiceDefinitionWithMethodCall(
            'babdev_websocket_server.periodic_manager.ping_doctrine_dbal_connections',
            'setLogger',
            [new Reference('logger')],
        );

        $this->assertContainerBuilderHasServiceDefinitionWithTag(
            'babdev_websocket_server.periodic_manager.ping_doctrine_dbal_connections',
            'monolog.logger',
            ['channel' => 'websocket'],
        );

        $this->assertContainerBuilderHasParameter('babdev_websocket_server.ping_dbal_connections', ['database_connection']);
    }

    public function testContainerIsLoadedWithSessionAuthenticationProviderConfigured(): void
    {
        $this->load([
            'authentication' => [
                'providers' => [
                    'session' => [
                        'firewalls' => 'main',
                    ],
                ],
            ],
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
                'session' => [
                    'handler_service_id' => 'session.handler.test',
                ],
            ],
        ]);

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.authentication.authenticator',
            0,
            new IteratorArgument([new Reference('babdev_websocket_server.authentication.provider.session.default')])
        );
    }

    public function testContainerIsLoadedWithConfiguredSessionFactory(): void
    {
        $this->load([
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'context' => [],
                'allowed_origins' => [],
                'blocked_ip_addresses' => [],
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
                'session' => [
                    'factory_service_id' => 'session.factory.test',
                ],
            ],
        ]);

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.server_middleware.initialize_session',
            1,
            new Reference('session.factory.test'),
        );

        $this->assertContainerBuilderNotHasService('babdev_websocket_server.server.server_middleware.reject_blocked_ip_address');
        $this->assertContainerBuilderNotHasService('babdev_websocket_server.server.server_middleware.restrict_to_allowed_origins');
        $this->assertContainerBuilderNotHasService('babdev_websocket_server.server.session.factory');
        $this->assertContainerBuilderNotHasService('babdev_websocket_server.server.session.storage.factory.read_only_native');
    }

    public function testContainerIsLoadedWithConfiguredSessionStorageFactory(): void
    {
        $this->load([
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'context' => [],
                'allowed_origins' => [],
                'blocked_ip_addresses' => [],
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
                'session' => [
                    'storage_factory_service_id' => 'session.storage.factory.test',
                ],
            ],
        ]);

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.server_middleware.initialize_session',
            1,
            new Reference('babdev_websocket_server.server.session.factory'),
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.session.factory',
            0,
            new Reference('session.storage.factory.test'),
        );

        $this->assertContainerBuilderNotHasService('babdev_websocket_server.server.server_middleware.reject_blocked_ip_address');
        $this->assertContainerBuilderNotHasService('babdev_websocket_server.server.server_middleware.restrict_to_allowed_origins');
        $this->assertContainerBuilderNotHasService('babdev_websocket_server.server.session.storage.factory.read_only_native');
    }

    public function testContainerIsLoadedWithConfiguredSessionHandler(): void
    {
        $this->load([
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'context' => [],
                'allowed_origins' => [],
                'blocked_ip_addresses' => [],
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
                'session' => [
                    'handler_service_id' => 'session.handler.test',
                ],
            ],
        ]);

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.server_middleware.initialize_session',
            1,
            new Reference('babdev_websocket_server.server.session.factory'),
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.session.factory',
            0,
            new Reference('babdev_websocket_server.server.session.storage.factory.read_only_native'),
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.session.storage.factory.read_only_native',
            3,
            new Reference('session.handler.test'),
        );

        $this->assertContainerBuilderNotHasService('babdev_websocket_server.server.server_middleware.reject_blocked_ip_address');
        $this->assertContainerBuilderNotHasService('babdev_websocket_server.server.server_middleware.restrict_to_allowed_origins');
    }

    public function testTheBlockedIpAddressCheckRunsAfterTheHttpRequestIsParsed(): void
    {
        $this->container->addCompilerPass(new BuildMiddlewareStackCompilerPass());

        $this->load([
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'allowed_origins' => [
                    'example.com',
                ],
                'blocked_ip_addresses' => [
                    '192.168.1.1',
                ],
                'trusted_proxies' => [
                    '10.0.0.1',
                ],
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
            ],
        ]);

        $this->compile();

        // The blocked address check needs the client address, which behind a trusted proxy is only known once the HTTP request has been parsed and the forwarded client address resolved
        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.server_middleware.parse_http_request',
            0,
            new Reference('babdev_websocket_server.server.server_middleware.resolve_forwarded_client_address'),
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.server_middleware.resolve_forwarded_client_address',
            0,
            new Reference('babdev_websocket_server.server.server_middleware.reject_blocked_ip_address'),
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.server_middleware.reject_blocked_ip_address',
            0,
            new Reference('babdev_websocket_server.server.server_middleware.restrict_to_allowed_origins'),
        );
    }

    public function testContainerIsLoadedWithTheRequestTimeoutDisabled(): void
    {
        $this->load([
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'request_timeout' => null,
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
            ],
        ]);

        self::assertThat($this->container->findDefinition('babdev_websocket_server.server.server_middleware.parse_http_request'), new LogicalNot(new DefinitionHasMethodCallConstraint('enableRequestTimeout')));
    }

    public function testContainerIsLoadedWithTheWriteBufferLimitDisabled(): void
    {
        $this->load([
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'write_buffer_limit' => null,
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
            ],
        ]);

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.factory.default',
            3,
            null,
        );
    }

    public function testContainerIsLoadedWithGracefulShutdownDisabled(): void
    {
        $this->load([
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'shutdown_timeout' => null,
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
            ],
        ]);

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.command.run_websocket_server',
            6,
            null,
        );
    }

    public function testContainerIsLoadedWithPayloadSizeLimits(): void
    {
        $this->load([
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'max_message_payload_size' => 1_048_576,
                'max_frame_payload_size' => 65_536,
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
            ],
        ]);

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.server_middleware.establish_websocket_connection',
            2,
            1_048_576,
        );

        $this->assertContainerBuilderHasServiceDefinitionWithArgument(
            'babdev_websocket_server.server.server_middleware.establish_websocket_connection',
            3,
            65_536,
        );
    }

    public function testContainerIsLoadedWithTheStrictSubProtocolCheckDisabled(): void
    {
        $this->load([
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'strict_sub_protocol_check' => false,
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
            ],
        ]);

        $this->assertContainerBuilderHasServiceDefinitionWithMethodCall(
            'babdev_websocket_server.server.server_middleware.establish_websocket_connection',
            'setStrictSubProtocolCheck',
            [false],
        );
    }

    public function testEnvironmentVariablesCanBeUsedForTheWriteBufferLimit(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension($this->getContainerExtensions()[0]);
        $container->setParameter('kernel.project_dir', __DIR__);
        $container->loadFromExtension('babdev_websocket', [
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'write_buffer_limit' => '%env(int:WEBSOCKET_WRITE_BUFFER_LIMIT)%',
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
            ],
        ]);

        // These process and validate the configuration with environment variable placeholders in the same way as compiling the container
        new RegisterEnvVarProcessorsPass()->process($container);
        new MergeExtensionConfigurationPass()->process($container);
        new ValidateEnvPlaceholdersPass()->process($container);

        self::assertSame(
            $container->getParameterBag()->get('env(int:WEBSOCKET_WRITE_BUFFER_LIMIT)'),
            $container->getDefinition('babdev_websocket_server.server.factory.default')->getArgument(3),
        );
    }

    public function testEnvironmentVariablesCanBeUsedForAllowedOrigins(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension($this->getContainerExtensions()[0]);
        $container->setParameter('kernel.project_dir', __DIR__);
        $container->loadFromExtension('babdev_websocket', [
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'allowed_origins' => ['%env(WEBSOCKET_ALLOWED_ORIGIN)%', 'https://%env(WEBSOCKET_ORIGIN_HOST)%'],
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
            ],
        ]);

        // These process and validate the configuration with environment variable placeholders in the same way as compiling the container
        new RegisterEnvVarProcessorsPass()->process($container);
        new MergeExtensionConfigurationPass()->process($container);
        new ValidateEnvPlaceholdersPass()->process($container);

        self::assertSame(
            ['%env(WEBSOCKET_ALLOWED_ORIGIN)%', 'https://%env(WEBSOCKET_ORIGIN_HOST)%'],
            $container->resolveEnvPlaceholders($container->getDefinition('babdev_websocket_server.server.server_middleware.restrict_to_allowed_origins')->getArgument(1)),
        );
    }

    public function testEnvironmentVariablesCanBeUsedForTheRequestTimeout(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension($this->getContainerExtensions()[0]);
        $container->setParameter('kernel.project_dir', __DIR__);
        $container->loadFromExtension('babdev_websocket', [
            'server' => [
                'uri' => 'tcp://127.0.0.1:8080',
                'request_timeout' => '%env(float:WEBSOCKET_REQUEST_TIMEOUT)%',
                'router' => [
                    'resource' => '%kernel.project_dir%/config/websocket_router.php',
                ],
            ],
        ]);

        // These process and validate the configuration with environment variable placeholders in the same way as compiling the container
        new RegisterEnvVarProcessorsPass()->process($container);
        new MergeExtensionConfigurationPass()->process($container);
        new ValidateEnvPlaceholdersPass()->process($container);

        self::assertThat(
            $container->getDefinition('babdev_websocket_server.server.server_middleware.parse_http_request'),
            new DefinitionHasMethodCallConstraint('enableRequestTimeout', [new Reference(LoopInterface::class), $container->getParameterBag()->get('env(float:WEBSOCKET_REQUEST_TIMEOUT)')]),
        );
    }

    /**
     * @return list<ExtensionInterface>
     */
    protected function getContainerExtensions(): array
    {
        $extension = new BabDevWebSocketExtension();
        $extension->addAuthenticationProviderFactory(new SessionAuthenticationProviderFactory());

        return [
            $extension,
        ];
    }
}
