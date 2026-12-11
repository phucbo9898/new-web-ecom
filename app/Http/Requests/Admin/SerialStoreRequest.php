<?php

namespace App\Http\Requests\Admin;

use App\Models\Product;
use App\Models\ProductSerial;
use App\Support\Imei;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Add IMEIs/serials in bulk to one variant of the product in the route: one per line. */
class SerialStoreRequest extends FormRequest
{
    public const MAX_LINES = 500;

    public function rules(): array
    {
        /** @var Product $product */
        $product = $this->route('product');

        return [
            'variant_id' => ['required', 'integer', Rule::exists('product_variants', 'id')->where('product_id', $product->id)],
            'serials' => ['required', 'string', 'max:30000'],
        ];
    }

    public function messages(): array
    {
        return [
            'variant_id.exists' => 'Choose a variant of this product.',
            'serials.required' => 'Enter at least one IMEI or serial number.',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->has('serials')) {
                return;
            }

            $numbers = $this->numbers();
            $lines = count($numbers);

            if ($lines === 0) {
                $validator->errors()->add('serials', 'Enter at least one IMEI or serial number.');

                return;
            }
            if ($lines > self::MAX_LINES) {
                $validator->errors()->add('serials', 'Add at most '.self::MAX_LINES." numbers at a time ({$lines} entered).");

                return;
            }

            $invalid = array_filter($numbers, fn ($n) => ! preg_match('/^[A-Z0-9][A-Z0-9-]{3,49}$/', $n));
            if ($invalid) {
                $validator->errors()->add('serials', 'These are not valid serial numbers (4–50 letters, digits or dashes): '.self::list($invalid).'.');
            }

            $badImei = array_filter($numbers, fn ($n) => Imei::looksLikeImei($n) && ! Imei::isValid($n));
            if ($badImei) {
                $validator->errors()->add('serials', 'These IMEIs have a wrong check digit (typo?): '.self::list($badImei).'.');
            }

            $repeated = array_keys(array_filter(array_count_values($numbers), fn ($count) => $count > 1));
            if ($repeated) {
                $validator->errors()->add('serials', 'These numbers are entered more than once: '.self::list($repeated).'.');
            }

            $existing = ProductSerial::whereIn('serial_number', array_unique($numbers))->pluck('serial_number')->all();
            if ($existing) {
                $validator->errors()->add('serials', 'These numbers already exist: '.self::list($existing).'.');
            }
        }];
    }

    /** @return list<string> trimmed, upper-cased, blank lines dropped */
    public function numbers(): array
    {
        return collect(preg_split('/\R/', (string) $this->input('serials')))
            ->map(fn ($line) => Str::upper(trim($line)))
            ->filter(fn ($line) => $line !== '')
            ->values()->all();
    }

    private static function list(array $values): string
    {
        $values = array_values(array_unique($values));
        $shown = implode(', ', array_slice($values, 0, 10));

        return count($values) > 10 ? $shown.' and '.(count($values) - 10).' more' : $shown;
    }
}
