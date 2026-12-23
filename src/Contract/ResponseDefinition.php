<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Contract;

final readonly class ResponseDefinition
{
    public function __construct(
        public string $status,
        public ?string $mediaType,
        public ?SchemaDefinition $schema,
        /** @var list<MediaTypeDefinition> Representations after version selection. */
        public array $content = [],
        /** @var array<array-key, mixed> Raw header definitions for this HTTP status. */
        public array $headers = [],
        /** @var array<string, mixed> */
        public array $links = [],
        /** @var array<string, mixed> */
        public array $annotations = [],
    ) {}
}
