<?php

namespace App\Enums;

enum AnprReviewStatus: string
{
    case AutoVerified = 'auto_verified';
    case PendingReview = 'pending_review';
    case Approved = 'approved';
    case Corrected = 'corrected';
    case Rejected = 'rejected';
}
