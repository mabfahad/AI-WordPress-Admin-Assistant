<?php
/**
 * Provider error.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when an AI provider request fails or returns something unusable.
 *
 * The message is safe to show to an administrator: it never contains the
 * API key.
 */
class ProviderException extends \RuntimeException {
}
