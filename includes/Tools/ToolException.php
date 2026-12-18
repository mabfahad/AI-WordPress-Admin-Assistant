<?php
/**
 * Tool error.
 *
 * @package AIAdminAssistant
 */

namespace AIAdminAssistant\Tools;

defined( 'ABSPATH' ) || exit;

/**
 * Thrown when a tool cannot run. The message is sent back to the model.
 */
class ToolException extends \RuntimeException {
}
