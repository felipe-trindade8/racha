<?php

namespace App\Enums;

enum AttendanceArrivalEnum: string
{
    case OnTime = 'on_time';
    // Answered the list after its deadline or arrived late.
    case Late = 'late';
    // Confirmed but did not show up.
    case Absent = 'absent';
}
