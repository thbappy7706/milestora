<?php

namespace App\Enums;

enum ImportStatus: string
{
    case Pending = 'pending';
    case Parsing = 'parsing';
    case NeedsReview = 'needs_review';
    case Imported = 'imported';
    case Failed = 'failed';
}
