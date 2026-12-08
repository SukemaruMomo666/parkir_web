<?php

namespace App\Enums;

enum NotificationPriority: string
{
    case Info = 'info';
    case Success = 'success';
    case Warning = 'warning';
    case Critical = 'critical';
}
