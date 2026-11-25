<?php

namespace App\Events;

/**
 * Fired by DataVersion::bump(), which only ever runs after the writing transaction committed. It carries no
 * payload on purpose: listeners learn that data changed, never what changed.
 */
final class DataVersionBumped {}
