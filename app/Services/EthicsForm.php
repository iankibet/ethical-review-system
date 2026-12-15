<?php

namespace App\Services;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EthicsForm
{
    public const TYPES = ['text', 'textarea', 'email', 'number', 'date', 'select', 'multiselect', 'file', 'study_team'];

    public const FILE = ['required', 'file', 'mimes:pdf,docx', 'extensions:pdf,docx', 'max:8192'];

    public function definition(array $input): array
    {
        $data = Validator::validate($input, [
            'steps' => ['required', 'array', 'list', 'max:20'],
            'steps.*' => ['array:title,fields'],
            'steps.*.title' => ['required', 'string', 'max:150'],
            'steps.*.fields' => ['required', 'array', 'list', 'max:80'],
            'steps.*.fields.*' => ['array:key,label,type,required,options,hint,when,max_files'],
            'steps.*.fields.*.key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,63}$/', 'distinct'],
            'steps.*.fields.*.label' => ['required', 'string', 'max:350'],
            'steps.*.fields.*.type' => ['required', Rule::in(self::TYPES)],
            'steps.*.fields.*.required' => ['required', 'boolean'],
            'steps.*.fields.*.options' => ['nullable', 'array', 'list', 'max:100'],
            'steps.*.fields.*.options.*' => ['required', 'string', 'max:150'],
            'steps.*.fields.*.hint' => ['nullable', 'string', 'max:500'],
            'steps.*.fields.*.when' => ['nullable', 'array:field,value', 'required_array_keys:field,value'],
            'steps.*.fields.*.when.field' => ['string', 'max:64'],
            'steps.*.fields.*.when.value' => ['string', 'max:150'],
            'steps.*.fields.*.max_files' => ['nullable', 'integer', 'min:1', 'max:10'],
        ]);

        $choices = [];
        foreach ($this->fields($data['steps']) as $field) {
            if (in_array($field['type'], ['select', 'multiselect'], true)) {
                $options = $field['options'] ?? [];
                if ($options === [] || array_values(array_unique($options)) !== $options) {
                    throw ValidationException::withMessages(['steps' => "Enter unique options for {$field['label']}."]);
                }
                $choices[$field['key']] = $options;
            }

            if (isset($field['when'])) {
                $source = $field['when']['field'];
                if ($source === $field['key'] || ! in_array($field['when']['value'], $choices[$source] ?? [], true)) {
                    throw ValidationException::withMessages([
                        'steps' => "Choose a valid option from a choice field that comes before {$field['label']}.",
                    ]);
                }
            }
        }

        return $data['steps'];
    }

    public function fields(array $steps): array
    {
        return array_merge(...array_column($steps, 'fields'));
    }

    public function visibleFields(array $steps, array $answers): array
    {
        $visible = [];
        foreach ($this->fields($steps) as $field) {
            $condition = $field['when'] ?? null;
            if ($condition === null || (
                isset($visible[$condition['field']]) &&
                in_array($condition['value'], (array) ($answers[$condition['field']] ?? []), true)
            )) {
                $visible[$field['key']] = $field;
            }
        }

        return $visible;
    }

    public function answers(array $fields, array $input, bool $complete = false): array
    {
        $rules = $labels = $teams = [];
        foreach ($fields as $field) {
            $key = $field['key'];
            if ($field['type'] === 'file') {
                continue;
            }

            $required = $complete && $field['required'];
            $rules[$key] = [$required ? 'required' : 'nullable', ...match ($field['type']) {
                'text' => ['string', 'max:255'],
                'textarea' => ['string', 'max:12000'],
                'email' => [$complete ? 'email' : 'string', 'max:255'],
                'number' => ['numeric', 'between:-1000000000000,1000000000000'],
                'date' => ['date_format:Y-m-d'],
                'select' => ['string', Rule::in($field['options'])],
                'multiselect' => ['array', 'list', 'max:100'],
                'study_team' => ['array:investigators,principal_id,sites'],
            }];
            $labels[$key] = $field['label'];
            if ($field['type'] === 'study_team') {
                $teams[$key] = $required;
                $rules += $this->teamRules($key, $complete);
                $labels += [
                    $key.'.investigators.*.name' => 'name for investigator :position',
                    $key.'.investigators.*.email' => 'email for investigator :position',
                    $key.'.sites.*.name' => 'name for site :position',
                    $key.'.sites.*.participant_count' => 'participant count for site :position',
                ];
            }
            if ($field['type'] === 'multiselect') {
                $rules[$key.'.*'] = ['required', 'distinct', Rule::in($field['options'])];
                $labels[$key.'.*'] = $field['label'];
            }
        }

        $validator = Validator::make($input, $rules, [], $labels);
        if ($complete) {
            $validator->after(function ($validator) use ($input, $teams) {
                foreach ($teams as $key => $required) {
                    $team = $input[$key] ?? [];
                    if (! is_array($team) || $validator->errors()->has($key) || $validator->errors()->has($key.'.*')) {
                        continue;
                    }

                    $investigators = array_column($team['investigators'] ?? [], 'id');
                    $sites = $team['sites'] ?? [];
                    if (($required || $investigators || $sites) && ! in_array($team['principal_id'] ?? null, $investigators, true)) {
                        $validator->errors()->add($key.'.principal_id', 'Select a principal investigator from the study team.');
                    }
                    foreach ($sites as $index => $site) {
                        if (! in_array($site['investigator_id'] ?? null, $investigators, true)) {
                            $validator->errors()->add($key.".sites.{$index}.investigator_id", 'Select a responsible investigator for this site.');
                        }
                    }
                }
            });
        }

        return $validator->validate();
    }

    private function teamRules(string $key, bool $complete): array
    {
        return [
            $key.'.principal_id' => ['nullable', 'uuid'],
            $key.'.investigators' => ['nullable', 'array', 'list', 'max:30'],
            $key.'.investigators.*' => ['array:id,name,email,institution'],
            $key.'.investigators.*.id' => ['required', 'distinct:strict', 'uuid'],
            $key.'.investigators.*.name' => [$complete ? 'required' : 'nullable', 'string', 'max:255'],
            $key.'.investigators.*.email' => ['nullable', $complete ? 'email' : 'string', 'max:255'],
            $key.'.investigators.*.institution' => ['nullable', 'string', 'max:255'],
            $key.'.sites' => ['nullable', 'array', 'list', 'max:50'],
            $key.'.sites.*' => ['array:id,name,country,investigator_id,participant_count,hospital'],
            $key.'.sites.*.id' => ['required', 'distinct:strict', 'uuid'],
            $key.'.sites.*.name' => [$complete ? 'required' : 'nullable', 'string', 'max:255'],
            $key.'.sites.*.country' => ['nullable', 'string', 'max:255'],
            $key.'.sites.*.investigator_id' => ['nullable', 'uuid'],
            $key.'.sites.*.participant_count' => ['nullable', $complete ? 'integer' : 'numeric', 'min:0', 'max:1000000000'],
            $key.'.sites.*.hospital' => ['nullable', 'string', 'max:500'],
        ];
    }
}
