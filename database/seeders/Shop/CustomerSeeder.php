<?php

namespace Database\Seeders\Shop;

use App\Models\User;
use App\Shop\Orders\DemoRandom;
use Faker\Factory as FakerFactory;
use Faker\Generator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Lunar\Models\Country;
use Lunar\Models\Customer;
use Lunar\Models\CustomerGroup;

/**
 * Demo customers: the two public demo accounts from scenarios.json plus
 * generated customers (fixed seed). Replaces all existing customers,
 * users and orders.
 */
class CustomerSeeder extends Seeder
{
    public const EMAIL_DOMAIN = 'kunden.example';

    private const FAKER_LOCALES = ['DE' => 'de_DE', 'AT' => 'de_AT', 'CH' => 'de_CH'];

    public function run(): void
    {
        self::clear();

        $scenarios = json_decode((string) file_get_contents(config('demo.scenarios')), true, flags: JSON_THROW_ON_ERROR);
        $random = new DemoRandom((int) config('demo.seed'));
        $group = CustomerGroup::query()->where('default', true)->firstOrFail();
        $countries = Country::query()->whereIn('iso2', array_keys(self::FAKER_LOCALES))->pluck('id', 'iso2');

        $demoPassword = Hash::make((string) config('demo.customer_password'));
        // Generated customers cannot log in: one random password nobody knows.
        $lockedPassword = Hash::make(Str::random(64));

        foreach ($scenarios['demo_customers'] as $data) {
            $this->createCustomer($data, $demoPassword, $group, $countries->all(), ['demo_key' => $data['key']]);
        }

        $fakers = [];
        for ($i = 1; $i <= $scenarios['generated']['customers']; $i++) {
            $country = $random->weighted($scenarios['generated']['countries']);
            $faker = $fakers[$country] ??= $this->faker($country);

            $this->createCustomer(
                self::fakeContact($faker, $country, $i),
                $lockedPassword,
                $group,
                $countries->all(),
                ['generated' => true],
            );
        }

        $this->command?->info(sprintf('Customers: %d.', Customer::query()->count()));
    }

    /**
     * Remove all demo customers, users and orders (staff accounts are kept).
     */
    public static function clear(): void
    {
        OrderSeeder::clear();

        DB::table('lunar_addresses')->delete();
        DB::table('lunar_customer_customer_group')->delete();
        DB::table('lunar_customer_user')->delete();
        DB::table('lunar_customers')->delete();
        DB::table('sessions')->whereNotNull('user_id')->delete();
        DB::table('users')->delete();
    }

    /**
     * @return array{title: string, first_name: string, last_name: string, email: string, phone: string, address: array{line_one: string, postcode: string, city: string, country: string}}
     */
    public static function fakeContact(Generator $faker, string $country, int $number): array
    {
        $title = $faker->randomElement(['Frau', 'Herr']);
        $firstName = $title === 'Frau' ? $faker->firstNameFemale() : $faker->firstNameMale();
        $lastName = $faker->lastName();

        return [
            'title' => $title,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => Str::slug("{$firstName}.{$lastName}", '.', 'de').".{$number}@".self::EMAIL_DOMAIN,
            'phone' => $faker->phoneNumber(),
            'address' => [
                'line_one' => $faker->streetAddress(),
                'postcode' => $faker->postcode(),
                'city' => $faker->city(),
                'country' => $country,
            ],
        ];
    }

    private function faker(string $country): Generator
    {
        $faker = FakerFactory::create(self::FAKER_LOCALES[$country]);
        $faker->seed((int) config('demo.seed') + crc32($country));

        return $faker;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, int>  $countries
     * @param  array<string, mixed>  $meta
     */
    private function createCustomer(array $data, string $passwordHash, CustomerGroup $group, array $countries, array $meta): void
    {
        // The "hashed" cast keeps values that are already hashed.
        $user = new User;
        $user->forceFill([
            'name' => "{$data['first_name']} {$data['last_name']}",
            'email' => $data['email'],
            'password' => $passwordHash,
            'email_verified_at' => now(),
        ])->save();

        $customer = Customer::query()->create([
            'title' => $data['title'] ?? null,
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'meta' => $meta,
        ]);
        $customer->customerGroups()->sync([$group->id]);
        $customer->users()->sync([$user->id]);

        $customer->addresses()->create([
            'title' => $data['title'] ?? null,
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'line_one' => $data['address']['line_one'],
            'postcode' => $data['address']['postcode'],
            'city' => $data['address']['city'],
            'country_id' => $countries[$data['address']['country']],
            'contact_email' => $data['email'],
            'contact_phone' => $data['phone'] ?? null,
            'shipping_default' => true,
            'billing_default' => true,
        ]);
    }
}
