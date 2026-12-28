<?php
declare(strict_types=1);

namespace SDKGenerator\Generator\Compiler;

use SDKClient\ContentType;
use SDKClient\Serializers\{CsvSerializer, XmlSerializer, YamlSerializer};
use SDKGenerator\Generator\Contract\{OperationDefinition, ParameterDefinition, ResponseDefinition, SchemaDefinition, SchemaKind};
use SDKGenerator\Generator\Generation\PhpLiteral;
use SDKGenerator\Generator\Parsing\{ResponseHeaderSupport, StreamingSupport};

final class OperationResponses
{
    /** @var array<string,string> */
    public private(set) array $dependencies = [];

    public function __construct(private readonly Types $types) {}

    /** @param array<string,string> $args
     *  @param list<string> $signature
     */
    public function compile(OperationDefinition $op, string $hint, string $route, array &$args, array &$signature, string &$doc): string
    {
        $type = '';
        $stream = false;
        $returns = $entries = $accept = [];
        foreach ($op->responses as $response) {
            $status = $response->status;
            $value = $this->entry($response, $hint . 'Response' . $status, $route . '\\Response' . $status, $type, $stream, $accept);
            $entries[] = (ctype_digit($status) ? (int) $status : PhpLiteral::export($status)) . " => $value";
            if ($status === 'default' || $status[0] < '4') {
                foreach (explode('|', $type) as $part) {
                    $returns[$part] = true;
                }
                if ($stream) {
                    $args['stream'] = 'true';
                }
                if (in_array($status, ['2XX', '3XX', 'default'], true)) {
                    $returns['null'] = true;
                }
            }
        }
        $args['responses'] = '[' . implode(', ', $entries) . ']';
        if (!isset($args['headers']) && (count($accept) > 1 || str_contains(implode('', $accept), ';'))) {
            $value = PhpLiteral::export(implode(', ', $accept));
            $signature[] = '?\SDKRuntime\Request\Headers $headers = null';
            $args['headers'] = "\$headers ?? (isset(\$connector->headers['accept']) ? null : new \\SDKRuntime\\Request\\Headers(['Accept' => $value]))";
        }
        if ($headers = ResponseHeaderSupport::forResponses($op->responses)) {
            $signature[] = '?\Closure $onResponse = null';
            $args['onResponse'] = '$onResponse';
            $doc .= "     * @param (\\Closure(\\Psr\\Http\\Message\\ResponseInterface): void)|null \$onResponse\n";
            foreach ($headers as $status => $fields) {
                $params = [];
                foreach ($fields as $wire => $field) {
                    if (is_string($field['type']) && $field['type'] !== 'array') {
                        $schema = new SchemaDefinition(SchemaKind::from($field['type']));
                        $params[] = new ParameterDefinition((string) $wire, 'header', $schema, false);
                    }
                }
                if ($params) {
                    $class = $this->types->parameterGroup('header', $params, $route . '\\Response' . $status);
                    $doc .= "     * @see $class::fromResponse() HTTP $status\n";
                }
            }
        }

        if (!$returns || array_keys($returns) === ['null']) {
            return 'void';
        }
        return isset($returns['mixed']) ? 'mixed' : implode('|', array_keys($returns));
    }

    /** @param array<string,string> $accept */
    private function entry(ResponseDefinition $response, string $hint, string $path, string &$type, bool &$stream, array &$accept): string
    {
        $type = 'null';
        $stream = false;
        if (isset($response->annotations['bodySuppressedByHttp'])) {
            return 'null';
        }
        $media = [];
        if ($response->mediaType !== null) {
            $media[$response->mediaType] = $response->schema;
        }
        foreach ($response->content as $item) {
            if ($item->unparsedSchema === null) {
                $media[$item->mediaType] ??= $item->schema;
            }
        }
        if (!$media) {
            return $response->schema ? $this->types->response($response->schema, $hint, $type, $path) : 'null';
        }

        $choices = $names = [];
        foreach (Types::representations($media, $path) as $mime => [$schema, $targetPath]) {
            if ($response->status[0] === '2') {
                $accept[$mime] = $mime;
            }
            $serializer = ContentType::resolve($mime);
            if ($serializer === YamlSerializer::class) {
                $this->dependencies['symfony/yaml'] = '^7.2 || ^8.0';
            }
            $resolved = $schema ? $this->types->resolve($schema) : null;
            if ($resolved?->format === 'binary') {
                $result = '\Psr\Http\Message\ResponseInterface';
                $target = $result . '::class';
                $stream = true;
            } elseif (StreamingSupport::encoding($mime) !== null
                || ($serializer === CsvSerializer::class && $schema && $resolved->kind !== SchemaKind::String)) {
                $result = '\Generator';
                $target = $schema ? $this->types->response($schema, $hint, path: $targetPath) : "'mixed'";
                $stream = true;
            } elseif (!$schema || $this->types->nullable($schema)) {
                $target = "'mixed'";
                $result = 'mixed';
            } else {
                $target = $this->types->response($schema, $hint, $result, $targetPath);
                if ($serializer === XmlSerializer::class && $result !== 'string') {
                    $this->dependencies['ext-simplexml'] = '*';
                }
            }
            $choices[] = PhpLiteral::export($mime) . " => $target";
            foreach (explode('|', $result) as $part) {
                $names[$part] = true;
            }
        }
        $type = isset($names['mixed']) ? 'mixed' : implode('|', array_keys($names));
        return count($choices) === 1 ? $target : '[' . implode(', ', $choices) . ']';
    }
}
