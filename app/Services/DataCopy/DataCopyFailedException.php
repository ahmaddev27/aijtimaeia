<?php

namespace App\Services\DataCopy;

use RuntimeException;

/** The mysqldump pipeline of the SQL copy ended with an error. The message holds the exit code and no data. */
class DataCopyFailedException extends RuntimeException {}
