<?php

namespace App\Plugins\ExmentAttendance;

/** Another request is writing the rows of the same person and did not finish in time (Att::alone). */
class Busy extends \RuntimeException
{
}
