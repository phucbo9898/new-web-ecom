<?php

namespace Database\Seeders;

use App\Enums\AttributeType;
use App\Enums\ProductStatus;
use App\Enums\SerialStatus;
use App\Models\Attribute;
use App\Models\AttributeValue;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Support\Imei;
use Illuminate\Database\Seeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Sample electronics catalog: categories, spec attributes, brands and products with variants and IMEI/serials.
 * For serial-tracked products, variant stock equals the number of in-stock serials.
 */
class CatalogSeeder extends Seeder
{
    /** @var array<string, Attribute> */
    private array $attributes = [];

    /** @var array<string, AttributeValue> keyed by "{attribute_code}:{vi value}" */
    private array $values = [];

    public function run(): void
    {
        $this->seedAttributes();
        $categories = $this->seedCategories();
        $brands = $this->seedBrands();

        foreach ($this->products() as $data) {
            $this->createProduct($data, $categories[$data['category']], $brands[$data['brand']]);
        }

        $this->seedWarrantyDemo();
    }

    /**
     * Sold/returned units to try the shop's warranty lookup with (listed in CLAUDE.md). They are not in stock,
     * so variant stock is unchanged. Orders arrive in phase 3, so these have no order item.
     */
    private function seedWarrantyDemo(): void
    {
        // [product (en name), serial, status, sold months ago]
        $units = [
            ['iPhone 16 Pro Max', Imei::withCheckDigit('35693803564380'), SerialStatus::Sold, 3],       // under warranty
            ['MacBook Air 13 M4', 'C02XG0FDJGH5', SerialStatus::Sold, 11],                            // about a month left
            ['Samsung Galaxy S25 Ultra', Imei::withCheckDigit('35291109876543'), SerialStatus::Sold, 15], // expired
            ['Xiaomi 15', Imei::withCheckDigit('35480210345678'), SerialStatus::Returned, 1],          // returned
        ];

        foreach ($units as [$name, $serial, $status, $monthsAgo]) {
            $product = Product::query()->where('name->en', $name)->with('defaultVariant')->firstOrFail();
            $soldAt = now()->subMonthsNoOverflow($monthsAgo)->startOfDay();

            $product->defaultVariant->serials()->create([
                'serial_number' => $serial,
                'status' => $status,
                'sold_at' => $soldAt,
                'warranty_expires_at' => $soldAt->copy()->addMonthsNoOverflow($product->warranty_months),
            ]);
        }
    }

    private function seedAttributes(): void
    {
        // code => [vi, en, type, unit, filterable, options [vi => en] or [vi => [en, hex]]]
        $definitions = [
            'color' => ['Màu sắc', 'Color', AttributeType::Select, null, true, [
                'Đen' => ['Black', '#1f2937'], 'Trắng' => ['White', '#f9fafb'], 'Xanh dương' => ['Blue', '#2563eb'],
                'Titan tự nhiên' => ['Natural Titanium', '#b5aa9a'], 'Bạc' => ['Silver', '#d1d5db'], 'Xám' => ['Gray', '#6b7280'],
            ]],
            'storage' => ['Dung lượng', 'Storage', AttributeType::Select, null, true, [
                '128GB' => '128GB', '256GB' => '256GB', '512GB' => '512GB', '1TB' => '1TB',
            ]],
            'ram' => ['RAM', 'RAM', AttributeType::Select, null, true, [
                '8GB' => '8GB', '12GB' => '12GB', '16GB' => '16GB', '32GB' => '32GB',
            ]],
            'os' => ['Hệ điều hành', 'Operating system', AttributeType::Select, null, true, [
                'iOS' => 'iOS', 'Android' => 'Android', 'iPadOS' => 'iPadOS', 'macOS' => 'macOS', 'Windows' => 'Windows',
            ]],
            'chip' => ['Chip xử lý', 'Chipset', AttributeType::Text, null, false, []],
            'cpu' => ['CPU', 'CPU', AttributeType::Text, null, false, []],
            'gpu' => ['Card đồ họa', 'Graphics card', AttributeType::Text, null, false, []],
            'screen_size' => ['Kích thước màn hình', 'Screen size', AttributeType::Number, 'inch', true, []],
            'battery' => ['Pin', 'Battery', AttributeType::Text, null, false, []],
            'weight' => ['Trọng lượng', 'Weight', AttributeType::Text, null, false, []],
            'connectivity' => ['Kết nối', 'Connectivity', AttributeType::Text, null, false, []],
        ];

        $sort = 0;
        foreach ($definitions as $code => [$vi, $en, $type, $unit, $filterable, $options]) {
            $attribute = Attribute::create([
                'code' => $code,
                'name' => ['vi' => $vi, 'en' => $en],
                'type' => $type,
                'unit' => $unit,
                'is_filterable' => $filterable,
                'sort_order' => $sort++,
            ]);
            $this->attributes[$code] = $attribute;

            $optionSort = 0;
            foreach ($options as $optionVi => $optionEn) {
                [$optionEn, $hex] = is_array($optionEn) ? $optionEn : [$optionEn, null];
                $this->values["$code:$optionVi"] = $attribute->values()->create([
                    'value' => ['vi' => $optionVi, 'en' => $optionEn],
                    'color_hex' => $hex,
                    'sort_order' => $optionSort++,
                ]);
            }
        }
    }

    /** @return array<string, Category> */
    private function seedCategories(): array
    {
        // key => [vi, en, parent key, spec codes]
        $definitions = [
            'phones' => ['Điện thoại', 'Phones', null, ['chip', 'ram', 'storage', 'screen_size', 'battery', 'os', 'color']],
            'laptops' => ['Laptop', 'Laptops', null, ['cpu', 'gpu', 'ram', 'storage', 'screen_size', 'weight', 'os', 'color']],
            'tablets' => ['Máy tính bảng', 'Tablets', null, ['chip', 'ram', 'storage', 'screen_size', 'os', 'color']],
            'accessories' => ['Phụ kiện', 'Accessories', null, []],
            'headphones' => ['Tai nghe', 'Headphones', 'accessories', ['connectivity', 'battery', 'color']],
            'chargers' => ['Sạc & cáp', 'Chargers & cables', 'accessories', ['connectivity', 'color']],
        ];

        $categories = [];
        $sort = 0;
        foreach ($definitions as $key => [$vi, $en, $parent, $specs]) {
            $category = Category::create([
                'parent_id' => $parent ? $categories[$parent]->id : null,
                'name' => ['vi' => $vi, 'en' => $en],
                'slug' => ['vi' => Str::slug($vi), 'en' => Str::slug($en)],
                'meta_title' => ['vi' => "$vi chính hãng, giá tốt", 'en' => "Genuine $en at the best price"],
                'sort_order' => $sort++,
            ]);

            foreach ($specs as $i => $code) {
                $category->specs()->attach($this->attributes[$code]->id, ['sort_order' => $i, 'is_required' => in_array($code, ['ram', 'storage'], true)]);
            }

            $categories[$key] = $category;
        }

        return $categories;
    }

    /** @return array<string, Brand> */
    private function seedBrands(): array
    {
        $brands = [];
        foreach (['Apple', 'Samsung', 'Xiaomi', 'Dell', 'ASUS', 'Sony', 'Anker'] as $i => $name) {
            $brands[$name] = Brand::create(['name' => $name, 'slug' => Str::slug($name), 'sort_order' => $i]);
        }

        return $brands;
    }

    /**
     * specs:    non-variant specs; select attributes reference an option by its vi value, others are free text [vi, en] or a string.
     * variants: list of [[attribute_code => vi option, ...], price, compare_at_price|null, stock].
     */
    private function products(): array
    {
        return [
            [
                'name' => 'iPhone 16 Pro Max', 'category' => 'phones', 'brand' => 'Apple', 'featured' => true,
                'short' => ['vi' => 'Chip A18 Pro, camera 48MP, khung titan', 'en' => 'A18 Pro chip, 48MP camera, titanium design'],
                'specs' => ['chip' => 'Apple A18 Pro', 'ram' => '8GB', 'screen_size' => '6.9', 'battery' => '4685 mAh', 'os' => 'iOS'],
                'variants' => [
                    [['storage' => '256GB', 'color' => 'Titan tự nhiên'], 30_990_000, 34_990_000, 5],
                    [['storage' => '256GB', 'color' => 'Đen'], 30_990_000, 34_990_000, 4],
                    [['storage' => '512GB', 'color' => 'Titan tự nhiên'], 36_990_000, 40_990_000, 3],
                    [['storage' => '1TB', 'color' => 'Đen'], 42_990_000, 46_990_000, 2],
                ],
            ],
            [
                'name' => 'iPhone 16', 'category' => 'phones', 'brand' => 'Apple',
                'short' => ['vi' => 'Chip A18, nút Camera Control mới', 'en' => 'A18 chip with the new Camera Control'],
                'specs' => ['chip' => 'Apple A18', 'ram' => '8GB', 'screen_size' => '6.1', 'battery' => '3561 mAh', 'os' => 'iOS'],
                'variants' => [
                    [['storage' => '128GB', 'color' => 'Đen'], 19_990_000, 22_990_000, 6],
                    [['storage' => '128GB', 'color' => 'Trắng'], 19_990_000, 22_990_000, 5],
                    [['storage' => '256GB', 'color' => 'Xanh dương'], 22_990_000, 25_990_000, 3],
                ],
            ],
            [
                'name' => 'Samsung Galaxy S25 Ultra', 'category' => 'phones', 'brand' => 'Samsung', 'featured' => true,
                'short' => ['vi' => 'Snapdragon 8 Elite, bút S Pen, camera 200MP', 'en' => 'Snapdragon 8 Elite, S Pen, 200MP camera'],
                'specs' => ['chip' => 'Snapdragon 8 Elite for Galaxy', 'ram' => '12GB', 'screen_size' => '6.9', 'battery' => '5000 mAh', 'os' => 'Android'],
                'variants' => [
                    [['storage' => '256GB', 'color' => 'Xám'], 28_990_000, 33_990_000, 5],
                    [['storage' => '512GB', 'color' => 'Đen'], 32_990_000, 37_990_000, 3],
                ],
            ],
            [
                'name' => 'Xiaomi 15', 'category' => 'phones', 'brand' => 'Xiaomi',
                'short' => ['vi' => 'Camera Leica, sạc nhanh 90W', 'en' => 'Leica camera, 90W fast charging'],
                'specs' => ['chip' => 'Snapdragon 8 Elite', 'ram' => '12GB', 'screen_size' => '6.36', 'battery' => '5400 mAh', 'os' => 'Android'],
                'variants' => [
                    [['storage' => '256GB', 'color' => 'Đen'], 18_990_000, 21_990_000, 6],
                    [['storage' => '512GB', 'color' => 'Trắng'], 21_490_000, null, 2],
                ],
            ],
            [
                'name' => 'MacBook Air 13 M4', 'category' => 'laptops', 'brand' => 'Apple', 'featured' => true,
                'short' => ['vi' => 'Chip M4, mỏng nhẹ, pin đến 18 giờ', 'en' => 'M4 chip, thin and light, up to 18h battery'],
                'specs' => ['cpu' => 'Apple M4 10 nhân', 'gpu' => ['GPU 8 nhân', '8-core GPU'], 'ram' => '16GB', 'screen_size' => '13.6', 'weight' => '1.24 kg', 'os' => 'macOS'],
                'variants' => [
                    [['storage' => '256GB', 'color' => 'Bạc'], 26_990_000, 28_990_000, 4],
                    [['storage' => '512GB', 'color' => 'Bạc'], 31_990_000, 33_990_000, 2],
                ],
            ],
            [
                'name' => 'Dell XPS 14', 'category' => 'laptops', 'brand' => 'Dell',
                'short' => ['vi' => 'Intel Core Ultra 7, màn hình OLED 3.2K', 'en' => 'Intel Core Ultra 7, 3.2K OLED display'],
                'specs' => ['cpu' => 'Intel Core Ultra 7 155H', 'gpu' => 'NVIDIA GeForce RTX 4050', 'ram' => '16GB', 'screen_size' => '14.5', 'weight' => '1.68 kg', 'os' => 'Windows'],
                'variants' => [
                    [['storage' => '512GB', 'color' => 'Xám'], 45_990_000, 49_990_000, 2],
                ],
            ],
            [
                'name' => 'ASUS ROG Zephyrus G14', 'category' => 'laptops', 'brand' => 'ASUS', 'featured' => true,
                'short' => ['vi' => 'Laptop gaming 14 inch mạnh mẽ', 'en' => 'Powerful 14-inch gaming laptop'],
                'specs' => ['cpu' => 'AMD Ryzen 9 8945HS', 'gpu' => 'NVIDIA GeForce RTX 4070', 'ram' => '32GB', 'screen_size' => '14', 'weight' => '1.5 kg', 'os' => 'Windows'],
                'variants' => [
                    [['storage' => '1TB', 'color' => 'Xám'], 52_990_000, 57_990_000, 3],
                ],
            ],
            [
                'name' => 'iPad Air 11 M3', 'category' => 'tablets', 'brand' => 'Apple',
                'short' => ['vi' => 'Chip M3, hỗ trợ Apple Pencil Pro', 'en' => 'M3 chip, Apple Pencil Pro support'],
                'specs' => ['chip' => 'Apple M3', 'ram' => '8GB', 'screen_size' => '11', 'os' => 'iPadOS'],
                'variants' => [
                    [['storage' => '128GB', 'color' => 'Xám'], 16_990_000, 17_990_000, 4],
                    [['storage' => '256GB', 'color' => 'Xanh dương'], 19_990_000, 20_990_000, 3],
                ],
            ],
            [
                'name' => 'Samsung Galaxy Tab S10 FE', 'category' => 'tablets', 'brand' => 'Samsung',
                'short' => ['vi' => 'Màn hình 10.9 inch, kèm bút S Pen', 'en' => '10.9-inch display, S Pen included'],
                'specs' => ['chip' => 'Exynos 1580', 'ram' => '8GB', 'screen_size' => '10.9', 'os' => 'Android'],
                'variants' => [
                    [['storage' => '128GB', 'color' => 'Xám'], 10_990_000, 12_990_000, 5],
                ],
            ],
            [
                'name' => 'AirPods Pro 2 USB-C', 'category' => 'headphones', 'brand' => 'Apple', 'featured' => true,
                'short' => ['vi' => 'Chống ồn chủ động, sạc USB-C', 'en' => 'Active noise cancellation, USB-C charging'],
                'specs' => ['connectivity' => 'Bluetooth 5.3', 'battery' => ['6 giờ (30 giờ kèm hộp sạc)', '6h (30h with case)']],
                'variants' => [
                    [['color' => 'Trắng'], 5_990_000, 6_790_000, 8],
                ],
            ],
            [
                'name' => 'Sony WH-1000XM5', 'category' => 'headphones', 'brand' => 'Sony',
                'short' => ['vi' => 'Tai nghe chụp tai chống ồn hàng đầu', 'en' => 'Industry-leading noise-cancelling headphones'],
                'specs' => ['connectivity' => 'Bluetooth 5.2', 'battery' => ['30 giờ', '30 hours']],
                'variants' => [
                    [['color' => 'Đen'], 7_490_000, 8_990_000, 4],
                    [['color' => 'Bạc'], 7_490_000, 8_990_000, 3],
                ],
            ],
            [
                'name' => 'Sạc Anker Nano 65W', 'name_en' => 'Anker Nano 65W Charger', 'category' => 'chargers', 'brand' => 'Anker',
                'serial' => false, 'warranty' => 18,
                'short' => ['vi' => 'Sạc nhanh GaN 3 cổng', 'en' => '3-port GaN fast charger'],
                'specs' => ['connectivity' => ['2 USB-C, 1 USB-A', '2x USB-C, 1x USB-A']],
                'variants' => [
                    [['color' => 'Trắng'], 1_190_000, 1_490_000, 50],
                ],
            ],
        ];
    }

    private function createProduct(array $data, Category $category, Brand $brand): void
    {
        $nameVi = $data['name'];
        $nameEn = $data['name_en'] ?? $data['name'];
        $trackSerial = $data['serial'] ?? true;
        $warranty = $data['warranty'] ?? 12;

        $product = Product::create([
            'category_id' => $category->id,
            'brand_id' => $brand->id,
            'name' => ['vi' => $nameVi, 'en' => $nameEn],
            'slug' => ['vi' => Str::slug($nameVi), 'en' => Str::slug($nameEn)],
            'short_description' => $data['short'],
            'description' => [
                'vi' => "<p>{$nameVi} chính hãng, bảo hành {$warranty} tháng.</p>",
                'en' => "<p>Genuine {$nameEn} with a {$warranty}-month warranty.</p>",
            ],
            'status' => ProductStatus::Active,
            'is_featured' => $data['featured'] ?? false,
            'track_serial' => $trackSerial,
            'warranty_months' => $warranty,
            'sold_count' => fake()->numberBetween(0, 200),
        ]);

        foreach ($data['specs'] as $code => $value) {
            $attribute = $this->attributes[$code];
            $option = is_string($value) ? ($this->values["$code:$value"] ?? null) : null;

            $product->attributeValues()->create([
                'attribute_id' => $attribute->id,
                'attribute_value_id' => $option?->id,
                'value' => $option ? null : (is_array($value) ? ['vi' => $value[0], 'en' => $value[1]] : ['vi' => $value, 'en' => $value]),
            ]);
        }

        foreach ($data['variants'] as $i => [$options, $price, $comparePrice, $stock]) {
            $variant = $product->variants()->create([
                'sku' => strtoupper(Str::slug($nameEn.' '.implode(' ', $options))),
                'price' => $price,
                'compare_at_price' => $comparePrice,
                'cost_price' => (int) round($price * 0.85, -4),
                'stock' => $stock,
                'is_default' => $i === 0,
                'sort_order' => $i,
            ]);

            $variant->options()->attach(array_values(Arr::map($options, fn ($vi, $code) => $this->values["$code:$vi"]->id)));

            if ($trackSerial) {
                for ($n = 0; $n < $stock; $n++) {
                    $variant->serials()->create([
                        'serial_number' => fake()->unique()->numerify('35#############'), // IMEI-like
                        'status' => SerialStatus::InStock,
                    ]);
                }
            }
        }
    }
}
