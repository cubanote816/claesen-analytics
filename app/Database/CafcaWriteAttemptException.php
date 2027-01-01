<?php

namespace App\Database;

use RuntimeException;

/**
 * CLA-846: raised by CafcaReadOnlyGuard when SQL that is not a plain read is
 * about to run on a `sqlsrv` connection (the third-party CAFCA ERP).
 */
class CafcaWriteAttemptException extends RuntimeException {}
