# Atom Validation

`atom-fm/validation` validates arrays with fluent schemas and objects with PHP attributes. It runs in plain PHP scripts as well as in Atom applications.

## Installation

```sh
composer require atom-fm/validation
```

## Validate arrays with a schema

Use a schema for input such as decoded JSON or form data. Add `required()`
when a field must be present and non-empty. For example, `email()` checks
the format of a supplied address and accepts an empty value on its own.

```php
use Atom\Validation\Schema;

$schema = Schema::make();
$schema->field("email")->required()->email();
$schema->field("quantity")->required()->numeric()->between(1, 10);

$result = $schema->validate(["email" => "invalid", "quantity" => 3]);

if ($result->failed()) {
    echo $result->first("email"), PHP_EOL;
}
```

Use `messages()` to group error messages by field for rendering, or
`errorsFor("email")` to inspect structured errors for one field. Each
error has a field, message, code, and parameters. The JSON representation
contains `valid` and `errors`.

## Validate objects with attributes

Save this example beside your Composer `vendor` directory and run it with PHP. The nested rules report errors using dotted property paths.

```php
<?php

declare(strict_types=1);

use Atom\Validation\Rules\Required;
use Atom\Validation\ValidateNested;
use Atom\Validation\Validator;

require __DIR__ . "/vendor/autoload.php";

final class ShippingAddress
{
    #[Required("Enter a postal code.")]
    public string $postalCode = "";
}

final class Order
{
    public function __construct(#[ValidateNested] public ShippingAddress $address)
    {
    }
}

$order = new Order(new ShippingAddress());
$validator = Validator::for();

echo $validator->validate($order)->first("address.postalCode"), PHP_EOL;

$order->address->postalCode = "71000";
echo $validator->validate($order)->passed() ? "Order valid" : "Order invalid", PHP_EOL;
```

From the monorepo root, run `composer install:validation` and `composer validation:check` to develop the package.

`Validator::for()` creates a validator that selects rules when you call
`validate()`. With an object, it uses the object's runtime class. In the
example above, it reads the attributes on `Order`, then follows
`#[ValidateNested]` to validate `ShippingAddress`.

For a plain array, pass the model class explicitly so the validator knows
where to find the attributes:

```php
$result = Validator::for(Order::class)->validate([
    "address" => ["postalCode" => ""],
]);

echo $result->first("address.postalCode"), PHP_EOL;
```

For a nested array, the validator finds the rules on the property's declared
class. For a nested object, it uses the object's runtime class. Both report
dotted paths such as `address.postalCode`.

You can also pass a fluent schema to `Validator::for($schema)` to use that
schema's rules.

Rule attributes and `#[ValidateNested]` apply to public instance properties. The validator skips private, protected, and static properties for both objects and arrays validated against a model class.

## Add a custom rule

Implement `ValidationRuleInterface` and register the rule with
`Field::rule()`. The context gives the rule access to sibling values in
the input. A rule returns `null` on success or a `ValidationError` on failure.

```php
use Atom\Validation\Schema;
use Atom\Validation\ValidationContext;
use Atom\Validation\ValidationError;
use Atom\Validation\ValidationRuleInterface;

final class MatchesField implements ValidationRuleInterface
{
    public function __construct(private readonly string $otherField)
    {
    }

    public function validate(mixed $value, ValidationContext $context): ?ValidationError
    {
        if ($value === ($context->data[$this->otherField] ?? null)) {
            return null;
        }

        return new ValidationError(
            $context->field,
            "This value must match {field}.",
            "matches_field",
            ["field" => $this->otherField]
        );
    }
}

$schema = Schema::make();
$schema->field("password")->required();
$schema->field("confirmation")->required()->rule(new MatchesField("password"));
$result = $schema->validate(["password" => "secret", "confirmation" => "different"]);
```

## Supported API

Validation is in maintenance mode. Routine changes focus on fixes, compatibility, and documentation for the APIs below.

| Area | Contract |
| --- | --- |
| Fluent validation | Build a `Schema` with `Schema::make()`, configure fields with `field()`, and call `validate()` with an array or object. Add rule objects with `Field::rule()`. |
| Attribute validation | Use `Validator::for()->validate($object)` to infer the model class or `Validator::for(Model::class)` to select it explicitly. `#[ValidateNested]` follows marked public instance properties and reports dotted paths. Nested arrays need a declared child class, and nested objects supply their runtime class. |
| Rules | Use the built-in classes under `Atom\Validation\Rules` in schemas or as property attributes. Use `Required` to enforce presence. Implement `ValidationRuleInterface` for custom rules that return a `ValidationError` or `null`. `ValidationContext` provides the field name, original target, and input data. |
| Results | Use `passed()` and `failed()` for status, `first()` and `errorsFor()` for a field, and `all()` for structured errors with codes and parameters. `messages()` groups message strings by field. JSON results contain `valid` and `errors`. |

Existing code can use the compatibility builder `Validation::create()`. Use `Schema::make()` for new schemas. Framework handles request hydration and page integration.

Messages substitute `{name}` placeholders using matching scalar error parameters. The original parameters remain available on the error. Unknown placeholders remain literal.

`Numeric`, `Min`, `Max`, and `Between` reject non-finite numbers, including numeric strings that overflow to infinity.
