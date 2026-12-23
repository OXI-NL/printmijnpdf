<?php

namespace App\Services\Accounting;

use RuntimeException;

/** Een stap die nu niet mag; de melding is bedoeld voor de eigenaar en staat zo op de pagina. */
class ReportException extends RuntimeException {}
