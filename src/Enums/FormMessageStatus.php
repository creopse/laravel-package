<?php

namespace Creopse\Creopse\Enums;

enum FormMessageStatus: string
{
    case NEW = 'new';
    case READ = 'read';
    case DONE = 'done';
    case SPAM = 'spam';
}
