<?php

namespace App\Commands\Users;

use RuntimeException;

/** Console access asked for someone who cannot hold it: anyone without the Admin flag (#834). */
class ConsoleAccessRefused extends RuntimeException {}
