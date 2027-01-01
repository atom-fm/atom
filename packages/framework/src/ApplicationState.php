<?php

declare(strict_types=1);

namespace Atom;

enum ApplicationState
{
    case Created;
    case Initializing;
    case Ready;
    case Failed;
    case Terminating;
    case Terminated;
}
