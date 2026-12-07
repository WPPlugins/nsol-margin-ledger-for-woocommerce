<?php
/**
 * NSOL Margin Ledger for WooCommerce - Dependency Injection Container
 *
 * A small PSR-11-style container (no external psr/container dependency).
 *
 * @package   NSOL\MarginLedger\Core
 * @since     1.0.0
 */

namespace NSOL\MarginLedger\Core;

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;


/**
 * Class Container
 *
 * Provides a lightweight dependency injection container with lazy loading
 * support for service factories.
 *
 * @package NSOL\MarginLedger\Core
 * @since   1.0.0
 */
class Container {

	/**
	 * Service entries.
	 *
	 * @var array<string, mixed>
	 */
	private array $entries = [];

	/**
	 * Service factories (callbacks for lazy instantiation).
	 *
	 * @var array<string, callable>
	 */
	private array $factories = [];

	/**
	 * Resolved singleton instances.
	 *
	 * @var array<string, object>
	 */
	private array $instances = [];

	/**
	 * Whether the container is frozen (no more registrations allowed).
	 *
	 * @var bool
	 */
	private bool $frozen = false;

	/**
	 * Register a service entry or factory.
	 *
	 * @param string      $id     Service identifier.
	 * @param mixed|callable $entry Service instance or factory callable.
	 * @param bool        $singleton Whether to cache the resolved instance.
	 *
	 * @return void
	 * @throws \RuntimeException If the container is frozen.
	 */
	public function register( string $id, mixed $entry, bool $singleton = true ): void {
		if ( $this->frozen ) {
			throw new \RuntimeException( 'Container is frozen. No more registrations allowed.' );
		}

		// Closures are objects, so test for them explicitly: they are factories.
		if ( $entry instanceof \Closure || ( is_callable( $entry ) && ! is_object( $entry ) ) ) {
			$this->factories[ $id ] = $entry;
			$this->entries[ $id ] = $singleton;
		} else {
			$this->entries[ $id ] = $entry;
			if ( is_object( $entry ) ) {
				$this->instances[ $id ] = $entry;
			}
		}
	}

	/**
	 * Register a singleton service factory.
	 *
	 * @param string   $id    Service identifier.
	 * @param callable $factory Factory callable.
	 *
	 * @return void
	 */
	public function singleton( string $id, callable $factory ): void {
		$this->register( $id, $factory, true );
	}

	/**
	 * Check if a service is registered.
	 *
	 * @param string $id Service identifier.
	 *
	 * @return bool
	 */
	public function has( string $id ): bool {
		return isset( $this->entries[ $id ] ) || isset( $this->instances[ $id ] );
	}

	/**
	 * Get a service entry.
	 *
	 * @param string $id Service identifier.
	 *
	 * @return mixed
	 * @throws ServiceNotFoundException If the service is not found.
	 */
	public function get( string $id ): mixed {
		// Return cached singleton instance.
		if ( isset( $this->instances[ $id ] ) ) {
			return $this->instances[ $id ];
		}

		// Resolve from factory.
		if ( isset( $this->factories[ $id ] ) ) {
			$factory = $this->factories[ $id ];
			$instance = $factory( $this );

			// Cache if singleton.
			if ( isset( $this->entries[ $id ] ) && $this->entries[ $id ] === true ) {
				$this->instances[ $id ] = $instance;
			}

			return $instance;
		}

		// Return direct entry.
		if ( isset( $this->entries[ $id ] ) ) {
			return $this->entries[ $id ];
		}

		// Autowire concrete classes whose constructor needs no arguments.
		if ( class_exists( $id ) ) {
			$reflection  = new \ReflectionClass( $id );
			$constructor = $reflection->getConstructor();
			if ( $reflection->isInstantiable() && ( null === $constructor || 0 === $constructor->getNumberOfRequiredParameters() ) ) {
				$instance               = $reflection->newInstance();
				$this->instances[ $id ] = $instance;
				return $instance;
			}
		}

		throw new ServiceNotFoundException( esc_html( "Service '{$id}' not found in container." ) );
	}

	/**
	 * Freeze the container to prevent further registrations.
	 *
	 * @return void
	 */
	public function freeze(): void {
		$this->frozen = true;
	}

	/**
	 * Check if the container is frozen.
	 *
	 * @return bool
	 */
	public function is_frozen(): bool {
		return $this->frozen;
	}

	/**
	 * Clear all registered services and instances.
	 *
	 * @return void
	 */
	public function reset(): void {
		$this->entries    = [];
		$this->factories  = [];
		$this->instances  = [];
		$this->frozen     = false;
	}
}
