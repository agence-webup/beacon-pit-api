<?php

namespace App\Support\Modules;

use App\Support\ContentType;
use App\Support\Modules\Contracts\HasTranslatableParameters;
use App\Support\Modules\Contracts\ModuleDefinition;
use App\Support\Modules\Definitions\AlertModuleDefinition;
use App\Support\Modules\Definitions\ClockWeatherModuleDefinition;
use App\Support\Modules\Definitions\CompositionModuleDefinition;
use App\Support\Modules\Definitions\DatetimeModuleDefinition;
use App\Support\Modules\Definitions\DomoticsModuleDefinition;
use App\Support\Modules\Definitions\EventModuleDefinition;
use App\Support\Modules\Definitions\ImageModuleDefinition;
use App\Support\Modules\Definitions\OrdersModuleDefinition;
use App\Support\Modules\Definitions\PixelArtModuleDefinition;
use App\Support\Modules\Definitions\TextModuleDefinition;
use App\Support\Modules\Definitions\WeatherModuleDefinition;
use App\Support\Translatable;
use Illuminate\Contracts\Validation\ValidationRule;
use InvalidArgumentException;

final class ModuleRegistry
{
    /** @var array<string, ModuleDefinition> */
    private array $definitions = [];

    /**
     * @param  bool  $includeAwaitingData  Also register the modules waiting for their external source ({@see ContentType::awaitingExternalData()}).
     */
    public function __construct(bool $includeAwaitingData = false)
    {
        foreach ($this->defaultDefinitions() as $definition) {
            if (! $includeAwaitingData && ContentType::isAwaitingExternalData($definition->key())) {
                continue;
            }

            $this->register($definition);
        }
    }

    public function register(ModuleDefinition $definition): void
    {
        $key = $definition->key();

        if ($key === '') {
            throw new InvalidArgumentException('A display module definition must declare a non-empty key.');
        }

        if (isset($this->definitions[$key])) {
            throw new InvalidArgumentException("Duplicate display module definition for key [{$key}].");
        }

        if (! in_array($definition->contentType(), ContentType::all(), true)) {
            throw new InvalidArgumentException("Display module [{$key}] declares unknown content type [{$definition->contentType()}].");
        }

        $undefined = array_diff(
            array_keys($definition->defaultParameters()),
            array_keys($definition->parameterValidationRules()),
        );

        if ($undefined !== []) {
            $keys = implode(', ', $undefined);

            throw new InvalidArgumentException("Display module [{$key}] defaults [{$keys}] without validation rules.");
        }

        $this->definitions[$key] = $definition;
    }

    public function has(string $key): bool
    {
        return isset($this->definitions[$key]);
    }

    public function get(string $key): ModuleDefinition
    {
        if (! $this->has($key)) {
            throw new InvalidArgumentException("Unknown display module [{$key}].");
        }

        return $this->definitions[$key];
    }

    /**
     * @return list<string>
     */
    public function types(): array
    {
        return array_keys($this->definitions);
    }

    /**
     * @return array<string, string>
     */
    public function labels(): array
    {
        $labels = [];

        foreach ($this->definitions as $key => $definition) {
            $labels[$key] = $definition->label();
        }

        return $labels;
    }

    /**
     * @return array<string, string>
     */
    public function descriptions(): array
    {
        $descriptions = [];

        foreach ($this->definitions as $key => $definition) {
            $descriptions[$key] = $definition->description();
        }

        return $descriptions;
    }

    /**
     * @return list<ModuleDefinition>
     */
    public function all(): array
    {
        return array_values($this->definitions);
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultParametersFor(string $key): array
    {
        return $this->get($key)->defaultParameters();
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    public function parameterValidationRulesFor(string $key): array
    {
        return $this->get($key)->parameterValidationRules();
    }

    /**
     * The parameters of a module that hold a text written once per language.
     *
     * @return list<string>
     */
    public function translatableParametersFor(string $key): array
    {
        $definition = $this->get($key);

        return $definition instanceof HasTranslatableParameters ? $definition->translatableParameters() : [];
    }

    /**
     * The parameters with each translatable text reduced to the given language (the default one when it was not
     * written in it), which is what a definition draws.
     *
     * @param  array<string, mixed>  $parameters
     * @return array<string, mixed>
     */
    public function parametersForLocale(string $key, array $parameters, string $locale): array
    {
        foreach ($this->translatableParametersFor($key) as $parameter) {
            if (array_key_exists($parameter, $parameters)) {
                $parameters[$parameter] = Translatable::resolve($parameters[$parameter], $locale);
            }
        }

        return $parameters;
    }

    /**
     * Built-in modules are registered here, one class per module.
     *
     * @return list<ModuleDefinition>
     */
    private function defaultDefinitions(): array
    {
        return [
            new DatetimeModuleDefinition,
            new WeatherModuleDefinition,
            new EventModuleDefinition,
            new OrdersModuleDefinition,
            new DomoticsModuleDefinition,
            new AlertModuleDefinition,
            new TextModuleDefinition,
            new ImageModuleDefinition,
            new ClockWeatherModuleDefinition,
            new PixelArtModuleDefinition,
            new CompositionModuleDefinition,
        ];
    }
}
