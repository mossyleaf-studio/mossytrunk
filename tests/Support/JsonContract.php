<?php

declare(strict_types=1);

namespace App\Tests\Support;

use JsonSchema\Validator;
use PHPUnit\Framework\Assert;

final class JsonContract
{
    public static function read(string $path): \stdClass
    {
        $data = json_decode((string) file_get_contents($path), flags: \JSON_THROW_ON_ERROR);
        Assert::assertInstanceOf(\stdClass::class, $data);

        return $data;
    }

    public static function assertValid(string $service, string $definition, mixed $payload, string $label): void
    {
        Assert::assertSame([], self::errors($service, $definition, $payload), $label.' does not follow '.$service.' '.$definition);
    }

    public static function assertRefused(string $service, string $definition, mixed $payload, string $field): void
    {
        $errors = self::errors($service, $definition, $payload);

        Assert::assertNotSame([], $errors, 'the contract accepted a payload without '.$field);
        Assert::assertStringContainsString($field, implode("\n", $errors));
    }

    public static function renamed(\stdClass $payload, string $from, string $to): \stdClass
    {
        $copy = json_decode((string) json_encode($payload), flags: \JSON_THROW_ON_ERROR);
        Assert::assertInstanceOf(\stdClass::class, $copy);
        Assert::assertObjectHasProperty($from, $copy);
        $copy->{$to} = $copy->{$from};
        unset($copy->{$from});

        return $copy;
    }

    /**
     * @return list<string>
     */
    private static function errors(string $service, string $definition, mixed $payload): array
    {
        $validator = new Validator();
        $validator->validate($payload, (object) ['$ref' => 'file://'.__DIR__.'/../Fixtures/'.$service.'/contract.schema.json#/definitions/'.$definition]);

        return array_values(array_map(
            static fn (mixed $error): string => \sprintf('%s: %s', Json::string($error, 'pointer'), Json::string($error, 'message')),
            $validator->getErrors(),
        ));
    }
}
