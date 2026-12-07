<?php
/**
 * Thrown when a service cannot be resolved from the container.
 *
 * @package NSOL\MarginLedger\Core
 */

namespace NSOL\MarginLedger\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Class ServiceNotFoundException
 */
class ServiceNotFoundException extends \RuntimeException {}
