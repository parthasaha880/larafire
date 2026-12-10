<?php

namespace Larafire\Enums;

enum RequestChannel: string
{
    case Web = 'web';
    case Mobile = 'mobile';
    case Api = 'api';
}
