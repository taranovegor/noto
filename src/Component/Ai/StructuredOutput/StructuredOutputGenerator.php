<?php

namespace App\Component\Ai\StructuredOutput;

use App\Component\Ai\StructuredOutput\Attribute\Schema;
use App\Component\Ai\StructuredOutput\Exception\UnsupportedSchemaTypeException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\PropertyInfo\PropertyTypeExtractorInterface;
use Symfony\Component\TypeInfo\Type;
use Symfony\Component\TypeInfo\Type\BuiltinType;
use Symfony\Component\TypeInfo\Type\CollectionType;
use Symfony\Component\TypeInfo\Type\NullableType;
use Symfony\Component\TypeInfo\Type\ObjectType;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

final readonly class StructuredOutputGenerator
{
    /**
     * Object schemas are memoized in the `cache.system` pool: a schema is a pure
     * function of the class's code, so it only changes on deploy (when that pool
     * is cleared). The type extractor resolves the element type of `array`
     * properties from their PHPDoc (e.g. `param list<object> $bar`), since PHP's
     * native `array` type carries no element information; it is the shared
     * `property_info` extractor — the same one the serializer uses to deserialize
     * the AI response — so a single PHPDoc declaration drives both schema
     * generation and deserialization.
     */
    public function __construct(
        #[Autowire(service: 'cache.system')]
        private CacheInterface $cache,
        private PropertyTypeExtractorInterface $typeExtractor,
    ) {
    }

    /**
     * Builds the Responses API `text.format` structured-output descriptor. Unlike
     * Chat Completions, the json_schema fields are flattened (name/schema/strict
     * sit directly under the format object).
     *
     * @param class-string $className
     *
     * @return array{type: string, name: string, schema: array<string, mixed>, strict: bool}
     *
     * @throws \ReflectionException
     */
    public function generate(string $className): array
    {
        $schema = $this->buildObjectSchema($className, []);

        return [
            'type' => 'json_schema',
            'name' => $this->schemaName($className),
            'schema' => $schema,
            'strict' => true,
        ];
    }

    /**
     * @param class-string       $className
     * @param list<class-string> $visited
     *
     * @return array{type: string, properties: array<string, mixed>, required: list<string>, additionalProperties: bool}
     *
     * @throws \ReflectionException
     * @throws \Psr\Cache\InvalidArgumentException
     */
    private function buildObjectSchema(string $className, array $visited): array
    {
        // Cycle detection must run before the cache lookup: a cyclic schema must
        // throw rather than resolve, and is therefore never cached.
        if (in_array($className, $visited, true)) {
            throw new UnsupportedSchemaTypeException(sprintf('Circular reference detected for class "%s".', $className));
        }

        return $this->cache->get(
            'structured_output.'.rawurlencode($className),
            fn (ItemInterface $item): array => $this->computeObjectSchema($className, $visited),
        );
    }

    /**
     * @param class-string       $className
     * @param list<class-string> $visited
     *
     * @return array{type: string, properties: array<string, mixed>, required: list<string>, additionalProperties: bool}
     *
     * @throws \ReflectionException
     */
    private function computeObjectSchema(string $className, array $visited): array
    {
        $visited[] = $className;

        $reflection = new \ReflectionClass($className);
        $constructor = $reflection->getConstructor();

        if (null === $constructor) {
            throw new UnsupportedSchemaTypeException(sprintf('Class "%s" must have a constructor to generate a JSON schema.', $className));
        }

        $properties = [];
        $required = [];

        foreach ($constructor->getParameters() as $parameter) {
            $name = $parameter->getName();
            $properties[$name] = $this->buildPropertySchema($parameter, $className, $visited);
            $required[] = $name;
        }

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => $required,
            'additionalProperties' => false,
        ];
    }

    /**
     * @param class-string       $className
     * @param list<class-string> $visited
     *
     * @return array<string, mixed>
     *
     * @throws \ReflectionException
     */
    private function buildPropertySchema(\ReflectionParameter $parameter, string $className, array $visited): array
    {
        $name = $parameter->getName();
        $type = $parameter->getType();

        if (null === $type) {
            throw new UnsupportedSchemaTypeException(sprintf('Property "%s" in class "%s" has no type declaration.', $name, $className));
        }

        if ($type instanceof \ReflectionNamedType) {
            return $this->buildPropertySchemaFromNamed($parameter, $className, $type, $visited);
        }

        throw new UnsupportedSchemaTypeException(sprintf('Property "%s" in class "%s" uses a union or intersection type, which is not supported.', $name, $className));
    }

    /**
     * @param class-string       $className
     * @param list<class-string> $visited
     *
     * @return array<string, mixed>
     *
     * @throws \ReflectionException
     */
    private function buildPropertySchemaFromNamed(
        \ReflectionParameter $parameter,
        string $className,
        \ReflectionNamedType $type,
        array $visited,
    ): array {
        $typeName = $type->getName();
        $ctx = new PropertyContext(
            className: $className,
            name: $parameter->getName(),
            allowsNull: $type->allowsNull(),
            attr: $this->getSchemaAttribute($parameter),
            visited: $visited,
        );

        if ('array' === $typeName) {
            return $this->applyNullable(
                ['type' => 'array', 'items' => $this->buildArrayItemSchema($parameter, $ctx, $visited)],
                $ctx,
            );
        }

        return $this->buildSchemaForTypeName($typeName, $ctx, $visited);
    }

    /**
     * @param list<class-string> $visited
     *
     * @return array<string, mixed>
     *
     * @throws \ReflectionException
     */
    private function buildSchemaForTypeName(string $typeName, PropertyContext $ctx, array $visited): array
    {
        if (enum_exists($typeName)) {
            return $this->buildEnumSchema($typeName, $ctx);
        }

        if ($this->isBuiltin($typeName)) {
            return $this->buildScalarSchema($typeName, $ctx);
        }

        if (class_exists($typeName)) {
            return $this->applyNullable($this->buildObjectSchema($typeName, $visited), $ctx);
        }

        throw new UnsupportedSchemaTypeException(sprintf('Property "%s" in class "%s" has unsupported type "%s".', $ctx->name, $ctx->className, $typeName));
    }

    /**
     * Resolves the schema for the elements of an `array` property. The element
     * type is read from PHPDoc (e.g. `@param list<Foo> $bar`), since the native
     * `array` type alone is not expressible as a JSON schema.
     *
     * @param list<class-string> $visited
     *
     * @return array<string, mixed>
     *
     * @throws \ReflectionException
     */
    private function buildArrayItemSchema(\ReflectionParameter $parameter, PropertyContext $ctx, array $visited): array
    {
        $type = $this->typeExtractor->getType($ctx->className, $parameter->getName());

        if (null === $type) {
            throw new UnsupportedSchemaTypeException(sprintf('Property "%s" in class "%s" is "array" without a PHPDoc element type. Declare it as a typed list, e.g. "@param list<Foo> $%s".', $ctx->name, $ctx->className, $parameter->getName()));
        }

        $collection = null;
        foreach ($type->traverse() as $candidate) {
            if ($candidate instanceof CollectionType) {
                $collection = $candidate;
                break;
            }
        }

        if (null === $collection) {
            throw new UnsupportedSchemaTypeException(sprintf('Property "%s" in class "%s" must be a typed list (e.g. "list<Foo>"); could not resolve an element type from "%s".', $ctx->name, $ctx->className, (string) $type));
        }

        [$itemTypeName, $itemAllowsNull] = $this->describeType($collection->getCollectionValueType(), $ctx);

        $itemCtx = new PropertyContext(
            className: $ctx->className,
            name: $ctx->name,
            allowsNull: $itemAllowsNull,
            attr: null,
            visited: $visited,
        );

        return $this->buildSchemaForTypeName($itemTypeName, $itemCtx, $visited);
    }

    /**
     * Reduces a TypeInfo type to a [typeName, allowsNull] pair the name-based
     * dispatch understands. Only scalars, objects and backed enums (which are
     * objects in TypeInfo) are supported as collection elements.
     *
     * @return array{string, bool}
     */
    private function describeType(Type $type, PropertyContext $ctx): array
    {
        $allowsNull = $type->isNullable();
        $base = $type instanceof NullableType ? $type->getWrappedType() : $type;

        if ($base instanceof ObjectType) {
            return [$base->getClassName(), $allowsNull];
        }

        // The reflection extractor resolves an untyped `array` to `list<mixed>`,
        // so an absent PHPDoc element type surfaces here as `mixed`.
        if ($base instanceof BuiltinType && 'mixed' !== $base->getTypeIdentifier()->value) {
            return [$base->getTypeIdentifier()->value, $allowsNull];
        }

        throw new UnsupportedSchemaTypeException(sprintf('Property "%s" in class "%s" is an array without a usable PHPDoc element type. Declare it as a typed list, e.g. "@param list<Foo> $%s".', $ctx->name, $ctx->className, $ctx->name));
    }

    /**
     * @param class-string $enumFqcn
     *
     * @return array<string, mixed>
     *
     * @throws \ReflectionException
     */
    private function buildEnumSchema(string $enumFqcn, PropertyContext $ctx): array
    {
        $reflection = new \ReflectionEnum($enumFqcn);

        if (!$reflection->isBacked()) {
            throw new UnsupportedSchemaTypeException(sprintf('Property "%s" in class "%s" is a non-backed enum "%s". Only backed enums are supported.', $ctx->name, $ctx->className, $enumFqcn));
        }

        $backingType = (string) $reflection->getBackingType();
        $jsonType = match ($backingType) {
            'int' => 'integer',
            'string' => 'string',
            default => throw new UnsupportedSchemaTypeException(sprintf('Property "%s" in class "%s": enum "%s" has unsupported backing type "%s".', $ctx->name, $ctx->className, $enumFqcn, $backingType)),
        };

        $enumValues = array_map(
            static fn (\ReflectionEnumBackedCase $case) => $case->getBackingValue(),
            $reflection->getCases(),
        );

        return $this->applyNullable([
            'type' => $jsonType,
            'enum' => $enumValues,
        ], $ctx);
    }

    /**
     * @return array<string, mixed>
     */
    private function buildScalarSchema(string $typeName, PropertyContext $ctx): array
    {
        $jsonType = match ($typeName) {
            'int' => 'integer',
            'float' => 'number',
            'bool' => 'boolean',
            'string' => 'string',
            default => throw new UnsupportedSchemaTypeException(sprintf('Property "%s" in class "%s" has unsupported scalar type "%s".', $ctx->name, $ctx->className, $typeName)),
        };

        return $this->applyNullable(['type' => $jsonType], $ctx);
    }

    /**
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private function applyNullable(array $schema, PropertyContext $ctx): array
    {
        if ($ctx->allowsNull) {
            $schema['type'] = [$schema['type'], 'null'];
        }

        if (null !== $ctx->attr?->description) {
            $schema['description'] = $ctx->attr->description;
        }

        return $schema;
    }

    private function getSchemaAttribute(\ReflectionParameter $parameter): ?object
    {
        return ($parameter->getAttributes(Schema::class)[0] ?? null)?->newInstance();
    }

    /**
     * @param class-string $className
     *
     * @throws \ReflectionException
     */
    private function schemaName(string $className): string
    {
        $reflection = new \ReflectionClass($className);
        $snake = preg_replace('/([a-z])([A-Z])/', '$1_$2', $reflection->getShortName());

        return mb_strtolower($snake ?? $reflection->getShortName());
    }

    private function isBuiltin(string $typeName): bool
    {
        return in_array($typeName, ['int', 'float', 'bool', 'string'], true);
    }
}
