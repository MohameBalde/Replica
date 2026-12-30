<?php

namespace App\Exceptions;

use RuntimeException;

/** La liste de produits ne se lit pas ; le message est écrit pour le commerçant et dit quoi faire. */
class UnreadableSheet extends RuntimeException {}
