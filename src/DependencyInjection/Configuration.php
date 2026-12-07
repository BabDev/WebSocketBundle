<?php declare(strict_types=1);

namespace BabDev\WebSocketBundle\DependencyInjection;

use BabDev\WebSocket\Server\Http\Origin;
use BabDev\WebSocket\Server\ReactPhpServer;
use BabDev\WebSocket\Server\Server;
use BabDev\WebSocketBundle\DependencyInjection\Config\NullableFloatNodeDefinition;
use BabDev\WebSocketBundle\DependencyInjection\Config\NullableIntegerNodeDefinition;
use BabDev\WebSocketBundle\DependencyInjection\Factory\Authentication\AuthenticationProviderFactory;
use Doctrine\DBAL\Connection;
use React\Socket\SocketServer;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;
use Symfony\Component\HttpFoundation\Session\SessionFactoryInterface;
use Symfony\Component\HttpFoundation\Session\Storage\SessionStorageFactoryInterface;

final readonly class Configuration implements ConfigurationInterface
{
    /**
     * @param AuthenticationProviderFactory[] $authenticationProviderFactories
     */
    public function __construct(private array $authenticationProviderFactories) {}

    /**
     * @return TreeBuilder<'array'>
     */
    public function getConfigTreeBuilder(): TreeBuilder
    {
        /** @var TreeBuilder<'array'> $treeBuilder */
        $treeBuilder = new TreeBuilder('babdev_websocket');

        $rootNode = $treeBuilder->getRootNode();

        $this->addAuthenticationSection($rootNode);
        $this->addServerSection($rootNode);

        // Without a session option the session middleware is not registered, so the session authentication provider would treat every user as anonymous
        $rootNode
            ->validate()
                ->ifTrue(static fn (array $config): bool => isset($config['authentication']['providers']['session']) && !isset($config['server']['session']['factory_service_id']) && !isset($config['server']['session']['storage_factory_service_id']) && !isset($config['server']['session']['handler_service_id']))
                ->thenInvalid('The session authentication provider requires one of the "server.session" options to be configured so the websocket server can read the session.')
            ->end()
        ;

        return $treeBuilder;
    }

    /**
     * @param ArrayNodeDefinition<TreeBuilder<'array'>> $rootNode
     */
    private function addAuthenticationSection(ArrayNodeDefinition $rootNode): void
    {
        $authenticationNode = $rootNode->children()
            ->arrayNode('authentication')
            ->addDefaultsIfNotSet();

        $this->addAuthenticationProvidersSection($authenticationNode);
    }

    /**
     * @param ArrayNodeDefinition<TreeBuilder<'array'>> $authenticationNode
     */
    private function addAuthenticationProvidersSection(ArrayNodeDefinition $authenticationNode): void
    {
        $providerNodeBuilder = $authenticationNode
            ->fixXmlConfig('provider')
            ->children()
                ->arrayNode('providers')
        ;

        foreach ($this->authenticationProviderFactories as $factory) {
            $name = str_replace('-', '_', $factory->getKey());
            $factoryNode = $providerNodeBuilder->children()->arrayNode($name)->canBeUnset();

            $factory->addConfiguration($factoryNode);
        }
    }

    /**
     * @param ArrayNodeDefinition<TreeBuilder<'array'>> $rootNode
     */
    private function addServerSection(ArrayNodeDefinition $rootNode): void
    {
        $rootNode->children()
            ->arrayNode('server')
                ->addDefaultsIfNotSet()
                ->children()
                    ->stringNode('identity')
                        ->info('An identifier for the websocket server, disclosed in the response to the WELCOME message from a WAMP client.')
                        ->defaultValue(Server::VERSION)
                    ->end()
                    ->integerNode('max_http_request_size')
                        ->info('The maximum size, in bytes, of the HTTP request used to open a websocket connection, including its headers; larger requests are rejected with a "413 Payload Too Large" response.')
                        ->defaultValue(4096)
                        ->min(1)
                    ->end()
                    ->append(
                        new NullableFloatNodeDefinition('request_timeout')
                            ->info('The time, in seconds, a client has to send its HTTP request before the connection is closed with a "408 Request Timeout" response.')
                            ->defaultValue(10.0)
                            ->positive()
                    )
                    ->append(
                        new NullableIntegerNodeDefinition('write_buffer_limit')
                            ->info('The number of bytes which can be written to a connection after its write buffer is full before the connection is closed.')
                            ->defaultValue(ReactPhpServer::DEFAULT_WRITE_BUFFER_LIMIT)
                            ->min(1)
                    )
                    ->append(
                        new NullableFloatNodeDefinition('shutdown_timeout')
                            ->info('The time, in seconds, to wait for connections to close when the server is stopped with a shutdown signal before they are forcibly closed.')
                            ->defaultValue(5.0)
                            ->min(0)
                    )
                    ->append(
                        new NullableIntegerNodeDefinition('max_message_payload_size')
                            ->info('The maximum size, in bytes, of a message received from a client before its connection is closed with a "1009 Message Too Big" close frame; null uses the default from the "ratchet/rfc6455" package (a quarter of the memory limit, unlimited when the memory limit is disabled) and 0 disables the limit.')
                            ->defaultNull()
                            ->min(0)
                    )
                    ->append(
                        new NullableIntegerNodeDefinition('max_frame_payload_size')
                            ->info('The maximum size, in bytes, of a single frame received from a client before its connection is closed with a "1009 Message Too Big" close frame; null uses the default from the "ratchet/rfc6455" package (a quarter of the memory limit, unlimited when the memory limit is disabled) and 0 disables the limit.')
                            ->defaultNull()
                            ->min(0)
                    )
                    ->integerNode('max_prefixes')
                        ->info('The maximum number of CURIE prefixes a client can register for its connection with the WAMP "PREFIX" message.')
                        ->defaultValue(100)
                        ->min(1)
                    ->end()
                    ->booleanNode('strict_sub_protocol_check')
                        ->info('Whether clients must request the "wamp" sub-protocol in their "Sec-WebSocket-Protocol" header, rejecting other clients with a "426 Upgrade Required" response.')
                        ->defaultTrue()
                    ->end()
                    ->scalarNode('uri')
                        ->isRequired()
                        ->cannotBeEmpty()
                        ->info('The default URI to listen for connections on.')
                    ->end()
                    ->variableNode('context')
                        ->info(\sprintf('Options used to configure the stream context, see the "%s" class documentation for more details.', SocketServer::class))
                        ->defaultValue([])
                        ->validate()
                            ->ifTrue(static fn (mixed $context): bool => !\is_array($context))
                            ->thenInvalid('The stream context options must be an array, %s given.')
                        ->end()
                    ->end()
                    ->arrayNode('allowed_origins')
                        ->info('A list of origins allowed to connect to the websocket server, each entry can be either a full origin (such as "https://example.com:8443") which must match the scheme, host, and port of the "Origin" header of the HTTP request, or a host (such as "example.com") which matches the host with any scheme or port.')
                        ->stringPrototype()
                            ->validate()
                                ->always(static function (string $origin): string {
                                    // An environment variable is validated with an empty value, so an empty value is left for the server to reject when the middleware is created
                                    if ('' === $origin) {
                                        return $origin;
                                    }

                                    // The server rejects an invalid origin when the middleware is created, this reports it when the container is compiled instead
                                    Origin::normalizeAllowedOrigin($origin);

                                    return $origin;
                                })
                            ->end()
                        ->end()
                    ->end()
                    ->arrayNode('blocked_ip_addresses')
                        ->info('A list of IP addresses which are not allowed to connect to the websocket server, each entry can be either a single address or a CIDR range.')
                        ->stringPrototype()
                            ->validate()
                                ->always(static function (string $address): string {
                                    // An environment variable is validated with an empty value, which never matches a client address
                                    if ('' === $address) {
                                        return $address;
                                    }

                                    [$ip, $netmask] = str_contains($address, '/') ? explode('/', $address, 2) : [$address, null];

                                    $maxNetmask = match (true) {
                                        false !== filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV4) => 32,
                                        false !== filter_var($ip, \FILTER_VALIDATE_IP, \FILTER_FLAG_IPV6) => 128,
                                        default => null,
                                    };

                                    if (null === $maxNetmask || (null !== $netmask && (!ctype_digit($netmask) || (int) $netmask > $maxNetmask))) {
                                        throw new \InvalidArgumentException(\sprintf('The blocked IP address "%s" is not a valid IP address or CIDR range.', $address));
                                    }

                                    return $address;
                                })
                            ->end()
                        ->end()
                    ->end()
                    ->arrayNode('trusted_proxies')
                        ->info('A list of reverse proxies trusted to forward the client IP address, using the same format as the "framework.trusted_proxies" option (single addresses, CIDR ranges, "PRIVATE_SUBNETS", or "REMOTE_ADDR"); can also be a comma-separated string, such as an environment variable.')
                        ->beforeNormalization()->ifString()->then(static fn (string $value): array => [$value])->end()
                        ->stringPrototype()->end()
                    ->end()
                    ->arrayNode('trusted_headers')
                        ->info('The forwarding headers trusted from the trusted proxies, using the same format as the "framework.trusted_headers" option; only the "forwarded" and "x-forwarded-for" headers are used to resolve the client IP address.')
                        ->beforeNormalization()->ifString()->then(static fn (string $value): array => [$value])->end()
                        ->stringPrototype()->end()
                        ->defaultValue(['x-forwarded-for'])
                    ->end()
                    ->append(
                        new NullableIntegerNodeDefinition('keepalive')
                            ->info('The interval, in seconds, at which connected clients are pinged, closing connections which do not respond before the next ping.')
                            ->defaultNull()
                            ->min(1)
                    )
                    ->append(
                        new NullableFloatNodeDefinition('close_handshake_timeout')
                            ->info('The time, in seconds, the server waits for a client to answer a close frame sent by the server before the connection is closed; null closes the connection as soon as the close frame is sent.')
                            ->defaultNull()
                            ->positive()
                    )
                    ->arrayNode('periodic')
                        ->addDefaultsIfNotSet()
                        ->children()
                            ->arrayNode('dbal')
                                ->addDefaultsIfNotSet()
                                ->children()
                                    ->arrayNode('connections')
                                        ->info(\sprintf('A list of "%s" services to ping.', Connection::class))
                                        ->stringPrototype()->end()
                                    ->end()
                                    ->integerNode('interval')
                                        ->defaultValue(60)
                                        ->min(1)
                                        ->info('The interval, in seconds, which connections are pinged.')
                                    ->end()
                                ->end()
                            ->end()
                        ->end()
                    ->end()
                    ->arrayNode('router')
                        ->addDefaultsIfNotSet()
                        ->children()
                            ->stringNode('resource')
                                ->isRequired()
                                ->cannotBeEmpty()
                                ->info('The main routing resource to import when loading the websocket server route definitions.')
                            ->end()
                        ->end()
                    ->end()
                    ->arrayNode('session')
                        ->addDefaultsIfNotSet()
                        ->children()
                            ->scalarNode('factory_service_id')
                                ->info(\sprintf('A service ID for a "%s" implementation to create the session service.', SessionFactoryInterface::class))
                            ->end()
                            ->scalarNode('storage_factory_service_id')
                                ->info(\sprintf('A service ID for a "%s" implementation to create the session storage service, used with the default session factory.', SessionStorageFactoryInterface::class))
                            ->end()
                            ->scalarNode('handler_service_id')
                                ->info(\sprintf('A service ID for a "%s" implementation to create the session handler, used with the default session storage factory.', \SessionHandlerInterface::class))
                            ->end()
                        ->end()
                        ->validate()
                            ->ifTrue(static function (array $config): bool {
                                $options = 0;
                                $options += isset($config['factory_service_id']) ? 1 : 0;
                                $options += isset($config['storage_factory_service_id']) ? 1 : 0;
                                $options += isset($config['handler_service_id']) ? 1 : 0;

                                return $options > 1;
                            })
                            ->thenInvalid('You must only set one session service option')
                        ->end()
                    ->end()
                ->end()
            ->end()
        ;
    }
}
