<?php

declare(strict_types=1);

namespace Manuxi\SuluForumBundle\Model;

enum TopicType: string
{
    case Question = 'question';
    case Discussion = 'discussion';
}
