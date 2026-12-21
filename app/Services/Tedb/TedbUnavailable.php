<?php

namespace App\Services\Tedb;

use RuntimeException;

/**
 * The Commission's service did not answer, or answered with something that is not a list of rates.
 */
final class TedbUnavailable extends RuntimeException {}
