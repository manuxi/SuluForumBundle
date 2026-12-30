<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Model;

enum PostFormat: string
{
    /** Written by members: Markdown without raw HTML. */
    case Markdown = 'markdown';

    /** Imported content: HTML which is sanitized on saving and on display. */
    case Html = 'html';
}
