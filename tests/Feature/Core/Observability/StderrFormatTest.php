<?php

use Illuminate\Support\Facades\Log;
use Monolog\Formatter\JsonFormatter;
use Monolog\Level;
use Monolog\LogRecord;

it('el canal stderr en JSON conserva el stack trace de una excepción', function () {
    config(['logging.channels.stderr.formatter' => JsonFormatter::class]);

    $handler = Log::channel('stderr')->getLogger()->getHandlers()[0];
    $record = new LogRecord(new DateTimeImmutable, 'test', Level::Error, 'x', ['exception' => new RuntimeException('x')]);

    $json = json_decode($handler->getFormatter()->format($record), true);

    expect($json['context']['exception']['trace'] ?? [])->not->toBeEmpty();
});
