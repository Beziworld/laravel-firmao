<?php

declare(strict_types=1);

arch('every source file declares strict types')
    ->expect('Beziworld\Firmao')
    ->toUseStrictTypes();

arch('no debugging statements are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('data objects are immutable')
    ->expect('Beziworld\Firmao\Data')
    ->toBeReadonly();

arch('exceptions share the package base exception')
    ->expect('Beziworld\Firmao\Exceptions')
    ->toExtend('Beziworld\Firmao\Exceptions\FirmaoException')
    ->ignoring('Beziworld\Firmao\Exceptions\FirmaoException');
