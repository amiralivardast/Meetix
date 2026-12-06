<?php

namespace App\Enums;

enum EventSubmissionType: string
{
    case CREATE = 'create';
    case UPDATE = 'update';
}
