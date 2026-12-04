<?php

namespace App\Services\Gkv;

use RuntimeException;

/** Fachlicher Fehler des GKV-Moduls; die Meldung ist fuer den Nutzer bestimmt. */
class GkvFehler extends RuntimeException
{
}
