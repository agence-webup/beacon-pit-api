<?php

namespace App\Support\Display;

use RuntimeException;

/**
 * A content cannot be shown on a display. The message is safe to show to the user.
 */
final class DisplayBroadcastException extends RuntimeException {}
