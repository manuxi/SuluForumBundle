<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Model;

enum TopicState: string
{
    case Open = 'open';
    case Solved = 'solved';
    case Locked = 'locked';
}
