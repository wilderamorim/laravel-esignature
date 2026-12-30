<?php

declare(strict_types=1);

namespace ElePHPant\ESignature\Tests\Fixtures\Acme;

use RuntimeException;

/** What the client of the imaginary provider throws. Its message is "refused", "limited" or "timeout". */
final class AcmeError extends RuntimeException {}
