<?php

namespace App\Integration\Dragnet;

use LogicException;

/**
 * A request was refused before it left the app because it was not a GET under the configured Dragnet base. This is a
 * programming error (read-only by construction, proposal §9.4), so it is a LogicException and never disguised as an
 * outage.
 */
class DragnetRequestRefused extends LogicException {}
