<?php

namespace App\Enums;

/** Where a Gmail thread stands with one matter. */
enum EmailFilingStatus: string
{
    /** The sync noticed someone on the matter is on the thread. Only the mailbox owner sees it. */
    case Suggested = 'suggested';

    /** Confirmed as part of the case file: everyone in the firm sees it on the matter. */
    case Filed = 'filed';

    /** "Not related" — and it won't be suggested again. */
    case Dismissed = 'dismissed';
}
