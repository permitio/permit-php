<?php

declare(strict_types=1);

namespace Permit;

/** The default of a field or argument that is left out. Null is a value, and can clear a field. */
enum NotSet
{
    /** Stands for a field or argument without a value, which is not the same as null. */
    case Value;
}
