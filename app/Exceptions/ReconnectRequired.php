<?php
namespace App\Exceptions;

/** The stored Google grant cannot be used any more; the user has to authorize again. */
class ReconnectRequired extends \RuntimeException {}
