<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\DatabaseEntity;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class MultiselectComponentTest extends TestCase
{
    use RefreshDatabase;

    private function xpath(string $html): DOMXPath
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $document->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($document);
    }

    /**
     * Name => raw value of every hidden input rendered in the HTML.
     *
     * @return array<string, string>
     */
    private function hiddenInputValues(string $html): array
    {
        $values = [];

        foreach ($this->xpath($html)->query('//input[@type="hidden"][@name]') as $input) {
            $values[$input->getAttribute('name')] = $input->getAttribute('value');
        }

        return $values;
    }

    /**
     * Decoded content of every options JSON script rendered in the HTML.
     *
     * @return list<mixed>
     */
    private function optionScripts(string $html): array
    {
        $scripts = [];

        foreach ($this->xpath($html)->query('//script[@type="application/json"]') as $script) {
            $scripts[] = json_decode($script->textContent, true, 512, JSON_THROW_ON_ERROR);
        }

        return $scripts;
    }

    private function userWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']));

        return $user;
    }

    private function createModule(string $code, bool $public): void
    {
        $factory = DatabaseEntity::factory();

        $public
            ? $factory->public()->create(['code' => $code])
            : $factory->private()->create(['code' => $code]);
    }

    public function test_it_renders_hidden_input_initial_selection_and_escaped_options(): void
    {
        $html = (string) $this->blade(
            '<x-multiselect name="countrySearch" :options="$options" :selected="$selected" />',
            [
                'options' => [
                    ['id' => 1, 'name' => 'Bosnia & "Herzegovina"'],
                    ['id' => 2, 'label' => "O'Brien </script> \\ path"],
                    ['id' => 3, 'title' => 'Plain'],
                ],
                'selected' => '["2","3"]',
            ]
        );

        $hidden = $this->hiddenInputValues($html);
        $this->assertArrayHasKey('countrySearch', $hidden);
        $this->assertSame(['2', '3'], json_decode($hidden['countrySearch'], true));

        $xpath = $this->xpath($html);
        $this->assertSame(1, $xpath->query('//script')->length, 'A label must not be able to open or close a script element.');

        $options = $this->optionScripts($html);
        $this->assertCount(1, $options);
        $this->assertSame([
            ['value' => '1', 'label' => 'Bosnia & "Herzegovina"'],
            ['value' => '2', 'label' => "O'Brien </script> \\ path"],
            ['value' => '3', 'label' => 'Plain'],
        ], $options[0]);

        $this->assertStringNotContainsString('Bosnia & "Herzegovina"', $html);
        $this->assertStringNotContainsString("O'Brien </script>", $html);

        $this->assertSame('Country', $xpath->query('//input[@role="combobox"]')->item(0)->getAttribute('aria-label'));
    }

    public function test_it_accepts_a_simple_key_label_list_and_array_selection(): void
    {
        $html = (string) $this->blade(
            '<x-multiselect name="matrixSearch" label="Matrix" :options="$options" :selected="$selected" />',
            [
                'options' => [10 => 'Water', 20 => 'Soil'],
                'selected' => [20],
            ]
        );

        $hidden = $this->hiddenInputValues($html);
        $this->assertArrayHasKey('matrixSearch', $hidden);
        $this->assertSame(['20'], json_decode($hidden['matrixSearch'], true));

        $options = $this->optionScripts($html);
        $this->assertCount(1, $options);
        $this->assertSame([
            ['value' => '10', 'label' => 'Water'],
            ['value' => '20', 'label' => 'Soil'],
        ], $options[0]);

        $this->assertSame('Matrix', $this->xpath($html)->query('//input[@role="combobox"]')->item(0)->getAttribute('aria-label'));
    }

    /**
     * Module code, role, public flag, route name, route query and the multiselect names of the page.
     *
     * @return array<string, array{0: string, 1: string, 2: bool, 3: string, 4: array<string, mixed>, 5: list<string>}>
     */
    public static function modulePages(): array
    {
        return [
            'literature' => ['literature', 'literature', true, 'literature.search.filter', [], [
                'projectSearch', 'countrySearch', 'classSearch', 'speciesSearch', 'tissueSearch', 'matrixSearch', 'typeOfNumericQuantitySearch',
            ]],
            'sars' => ['sars', 'sars', true, 'sars.search.filter', [], [
                'countrySearch', 'matrixSearch', 'laboratorySearch',
            ]],
            'bioactivity' => ['bioactivity', 'bioactivity', false, 'bioactivity.search.filter', [], [
                'endpoints', 'adverse_effects', 'effect_types', 'assays',
            ]],
            'susdat filter' => ['susdat', 'susdat', true, 'substances.search.filter', [], [
                'sourcesSearch',
            ]],
            'susdat index by category' => ['susdat', 'susdat', true, 'substances.index', ['searchCategory' => 1], [
                'categoriesSearch',
            ]],
            'susdat index by source' => ['susdat', 'susdat', true, 'substances.index', ['searchSource' => 1], [
                'sourcesSearch',
            ]],
            'arbg gene' => ['arbg', 'arbg', true, 'arbg.gene.search.filter', [], [
                'countrySearch', 'matrixSearch', 'geneNameSearch', 'organisationSearch',
            ]],
            'arbg bacteria' => ['arbg', 'arbg', true, 'arbg.bacteria.search.filter', [], [
                'countrySearch', 'matrixSearch', 'bacterialGroupSearch', 'organisationSearch',
            ]],
            'passive' => ['passive', 'passive', true, 'passive.search.filter', [], [
                'countrySearch', 'matrixSearch',
            ]],
            'empodat suspect' => ['empodat_suspect', 'admin', true, 'empodat_suspect.search.filter', [], [
                'fileSearch', 'countrySearch', 'matrixSearch', 'sourceSearch', 'confidenceLevelSearch',
            ]],
            'indoor' => ['indoor', 'indoor', true, 'indoor.search.filter', [], [
                'countrySearch', 'matrixSearch', 'environmentTypeSearch', 'environmentCategorySearch', 'concentrationIndicatorSearch', 'sourceSearch',
            ]],
            'empodat' => ['empodat', 'empodat', true, 'codsearch.filter', [], [
                'countrySearch', 'matrixSearch', 'sourceSearch', 'concentrationIndicatorSearch', 'typeDataSourcesSearch', 'dataSourceOrganisationSearch', 'dataSourceLaboratorySearch', 'analyticalMethodSearch', 'qualityAnalyticalMethodsSearch',
            ]],
            'bioassay' => ['bioassay', 'bioassay', true, 'bioassay.search.filter', [], [
                'countrySearch', 'bioassayNameSearch', 'endpointSearch', 'determinandSearch',
            ]],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  list<string>  $names
     */
    #[DataProvider('modulePages')]
    public function test_module_page_renders_every_multiselect_with_a_json_array_value(string $module, string $role, bool $public, string $routeName, array $query, array $names): void
    {
        $this->withoutVite();
        $this->createModule($module, $public);

        $response = $this->actingAs($this->userWithRole($role))->get(route($routeName, $query));

        $response->assertOk();

        $hidden = $this->hiddenInputValues($response->getContent());

        foreach ($names as $name) {
            $this->assertArrayHasKey($name, $hidden, "{$routeName} does not render the multiselect {$name}");
            $this->assertIsArray(json_decode($hidden[$name], true), "{$routeName}: {$name} is not a JSON array");
        }
    }

    /**
     * Module code, role, public flag, HTTP method, route name, the first multiselect field of the filter view and extra input.
     *
     * @return array<string, array{0: string, 1: string, 2: bool, 3: string, 4: string, 5: string, 6: array<string, mixed>}>
     */
    public static function moduleSearches(): array
    {
        return [
            'literature' => ['literature', 'literature', true, 'get', 'literature.search.search', 'projectSearch', []],
            'sars' => ['sars', 'sars', true, 'get', 'sars.search.search', 'countrySearch', []],
            'bioactivity' => ['bioactivity', 'bioactivity', false, 'post', 'bioactivity.search.results', 'endpoints', []],
            'susdat' => ['susdat', 'susdat', true, 'get', 'substances.search.search', 'sourcesSearch', ['searchSource' => 1]],
            'arbg gene' => ['arbg', 'arbg', true, 'get', 'arbg.gene.search.search', 'countrySearch', []],
            'arbg bacteria' => ['arbg', 'arbg', true, 'get', 'arbg.bacteria.search.search', 'countrySearch', []],
            'passive' => ['passive', 'passive', true, 'get', 'passive.search.search', 'countrySearch', []],
            'empodat suspect' => ['empodat_suspect', 'empodat_suspect', true, 'get', 'empodat_suspect.search.search', 'fileSearch', []],
            'indoor' => ['indoor', 'indoor', true, 'get', 'indoor.search.search', 'countrySearch', []],
            'empodat' => ['empodat', 'empodat', true, 'get', 'codsearch.search', 'countrySearch', []],
            'bioassay' => ['bioassay', 'bioassay', true, 'get', 'bioassay.search.search', 'countrySearch', []],
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    #[DataProvider('moduleSearches')]
    public function test_module_search_accepts_the_value_format_sent_by_the_component(string $module, string $role, bool $public, string $method, string $routeName, string $field, array $extra): void
    {
        $this->withoutVite();
        $this->createModule($module, $public);

        $payload = $extra + [$field => json_encode(['1'])];
        $url = route($routeName);

        $response = $method === 'post'
            ? $this->actingAs($this->userWithRole($role))->post($url, $payload)
            : $this->actingAs($this->userWithRole($role))->get($url.'?'.http_build_query($payload));

        $this->assertLessThan(500, $response->getStatusCode(), "{$routeName} failed with {$field} sent as a JSON string");
    }
}
