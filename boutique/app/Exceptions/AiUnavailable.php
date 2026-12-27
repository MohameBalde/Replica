<?php

namespace App\Exceptions;

use RuntimeException;

/** L'IA n'a pas pu aider ; le message est écrit pour le commerçant, qui remplit sa fiche lui-même. */
class AiUnavailable extends RuntimeException {}
