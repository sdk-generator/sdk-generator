<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Generation;

/**
 * Everything the resource emitter needs from what the contract emitter already worked out: security schemes,
 * response and error metadata, the public arguments of each operation and the parameter types.
 */
final readonly class ResourceContext
{
    /**
     * @param array<string,array<string,mixed>> $successTypes Operation ID => success description.
     * @param array<string,array<int|string,array{type:?string,schemaNullable:bool,rules?:array<string,mixed>,mediaType?:string}>> $errorResponses
     * @param array<string,array{identifier:?array,payload:?array}> $requestTypes Operation ID => public arguments.
     * @param array<string,string> $groupOverrides
     * @param list<\SDKGenerator\Generator\Contract\ModelDefinition> $formModels
     * @param list<\SDKGenerator\Generator\Contract\SecuritySchemeDefinition> $securitySchemes
     */
    public function __construct(
        public array $securitySchemes,
        public array $successTypes,
        public array $requestTypes = [],
        public array $errorResponses = [],
        public ParameterTypes $parameterTypes = new ParameterTypes(),
        public array $formModels = [],
        public array $groupOverrides = [],
    ) {}
}
