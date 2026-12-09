<?php

namespace Tests;

use PHPUnit\Framework\TestCase;
use function class_exists;
use function dirname;
use function interface_exists;
use function file_get_contents;
use function preg_match_all;
use function trait_exists;

class ReadmeTest extends TestCase
{
    public function test_every_imported_class_exists(): void
    {
        preg_match_all(
            '/^use (Laragear\\\\Transbank\\\\[\w\\\\]+);$/m',
            file_get_contents(dirname(__DIR__).'/README.md'),
            $matches
        );

        static::assertNotEmpty($matches[1]);

        foreach ($matches[1] as $class) {
            static::assertTrue(class_exists($class) || trait_exists($class) || interface_exists($class), "The README imports [$class], which does not exist.");
        }
    }
}
