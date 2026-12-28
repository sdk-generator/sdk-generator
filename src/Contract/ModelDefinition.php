<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Contract;

final readonly class ModelDefinition
{
    public const string QUALIFIED = '/^[a-f0-9]{64}\.(.+)$/iD';

    /** @param null|array{path:string,method:string,parent:string} $origin */
    public function __construct(
        public string $name,
        public SchemaDefinition $schema,
        public ?array $origin = null,
    ) {}
}
