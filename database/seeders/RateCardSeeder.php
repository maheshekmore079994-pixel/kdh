<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceVariant;
use App\Models\Unit;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Imports the KDH counter rate card supplied by the business owner.
 *
 * This seeder is intentionally separate from ConfigurationSeeder so prices are
 * never changed by a normal configuration seed. It is safe to run repeatedly.
 *
 * New rate-card-only services are hidden from the public website; they remain
 * active in the admin catalogue and POS.
 */
class RateCardSeeder extends Seeder
{
    public function run(): void
    {
        $this->ensureUnits();

        $xerox = $this->category('Xerox & Printing', 'xerox-printing', 1, true);
        $typing = $this->category('Scanning & Typing', 'scanning-typing', 2, true);
        $online = $this->category('Online Applications', 'online-applications', 3, true);
        $government = $this->category('Government Services', 'government-services', 4, true);
        $finishing = $this->category('Finishing', 'finishing', 5, true);
        $other = $this->category('Other Digital Services', 'other-digital-services', 6, true);
        $certificates = $this->category('Certificates & Registration', 'certificates-registration', 7, false);

        // 1–8: Xerox & printing
        $this->service($xerox, 'KDH-RC-001', 'Black & white Xerox', 'page', '3.00', 1, ['Black & white Xerox'], null);
        $this->service($xerox, 'KDH-RC-002', 'Photomat Xerox', 'page', '5.00', 2, [], false);
        $this->service($xerox, 'KDH-RC-003', 'Colour Xerox', 'page', '10.00', 3, [], false);
        $this->service($xerox, 'KDH-RC-004', 'Black & white printing', 'page', '5.00', 4, ['Black & white printing'], null);
        $this->service($xerox, 'KDH-RC-005', 'Passport Photo', 'set', '70.00', 5, [], false, 'Minimum 8 copies.');
        $this->service($xerox, 'KDH-RC-006', 'A4 Paper Typing', 'page', '40.00', 6, [], false);
        $this->service($xerox, 'KDH-RC-007', 'Font Set & Print', 'page', '10.00', 7, [], false);
        $this->service($xerox, 'KDH-RC-008', 'Aadhaar Address Change Form Print', 'form', '30.00', 8, [], false);

        // 9–13: Lamination
        $lamination = $this->service(
            $finishing,
            'KDH-RC-009',
            'Lamination',
            'pcs',
            null,
            9,
            ['Lamination'],
            null,
        );
        $this->variants($lamination, [
            ['name' => 'A4', 'price' => '25.00', 'sort' => 1],
            ['name' => 'ID Card', 'price' => '15.00', 'sort' => 2],
            ['name' => 'Legal', 'price' => '30.00', 'sort' => 3],
            ['name' => 'A3', 'price' => '40.00', 'sort' => 4],
            ['name' => 'Aadhaar (Photo Paper)', 'price' => '60.00', 'sort' => 5],
        ]);

        // 14–28: Online & government services
        $this->service($other, 'KDH-RC-014', 'Money Transfer (up to ₹1,000)', 'txn', '15.00', 14, [], false);
        $this->service($other, 'KDH-RC-015', 'Smart Card', 'card', '100.00', 15, [], false);
        $this->service($government, 'KDH-RC-016', 'Gazette (Rajpatra)', 'doc', '1200.00', 16, [], false);

        $formFilling = $this->service($online, 'KDH-RC-017', 'Form Filling', 'form', null, 17, [], false);
        $this->variants($formFilling, [
            ['name' => 'Without document upload', 'price' => '100.00', 'sort' => 1],
            ['name' => 'Including document upload', 'price' => '150.00', 'sort' => 2],
        ]);

        $this->service($government, 'KDH-RC-019', 'PF KYC', 'pcs', '50.00', 19, [], false);
        $this->service($government, 'KDH-RC-020', 'PF Activation', 'pcs', '50.00', 20, [], false);
        $this->service($government, 'KDH-RC-021', 'PF Password Change', 'pcs', '50.00', 21, [], false);
        $this->service($government, 'KDH-RC-022', 'PF Withdrawal (Digital)', 'pcs', '100.00', 22, [], false);
        $this->service($government, 'KDH-RC-023', 'PF Nomination', 'pcs', '100.00', 23, [], false);
        $this->service($government, 'KDH-RC-024', 'Digital Satbara (7/12)', 'copy', '30.00', 24, [], false);
        $this->service($government, 'KDH-RC-025', 'New Voter Registration Form', 'form', '100.00', 25, [], false);
        $this->service($government, 'KDH-RC-026', 'Voter Card Correction', 'form', '50.00', 26, [], false);

        $ayushman = $this->service($government, 'KDH-RC-027', 'Ayushman Card', 'card', null, 27, [], false);
        $this->variants($ayushman, [
            ['name' => 'With Smart Card', 'price' => '150.00', 'sort' => 1],
            ['name' => 'With Lamination', 'price' => '100.00', 'sort' => 2],
        ]);

        // 29–38: Certificates & registration
        $casteValidity = $this->service($certificates, 'KDH-RC-029', 'Caste Validity', 'doc', null, 29, [], false);
        $this->variants($casteValidity, [
            ['name' => 'Certificate with affidavit', 'price' => '1200.00', 'sort' => 1],
            ['name' => 'Form without affidavit', 'price' => '400.00', 'sort' => 2],
        ]);

        $rentAgreement = $this->service($certificates, 'KDH-RC-031', 'Rental Agreement', 'doc', null, 31, [], false);
        $this->variants($rentAgreement, [
            ['name' => 'With Notary', 'price' => '500.00', 'sort' => 1],
            ['name' => 'Without Notary', 'price' => '350.00', 'sort' => 2],
        ]);

        $this->service($certificates, 'KDH-RC-033', 'Gap Certificate', 'doc', '400.00', 33, [], false);

        $policeCharacter = $this->service($certificates, 'KDH-RC-034', 'Police Character Certificate', 'doc', null, 34, [], false);
        $this->variants($policeCharacter, [
            ['name' => 'General', 'price' => '300.00', 'sort' => 1],
            ['name' => 'Security', 'price' => '400.00', 'sort' => 2],
        ]);

        $this->service($certificates, 'KDH-RC-036', 'PAN Card', 'card', '300.00', 36, [], false);
        $this->service($certificates, 'KDH-RC-037', 'Gumasta License Renewal', 'doc', '500.00', 37, [], false);
        $this->service($certificates, 'KDH-RC-038', 'Udyog Aadhaar', 'doc', '300.00', 38, [], false);

        // 39–40: Applications & typing
        $this->service($typing, 'KDH-RC-039', 'Application on Plain Paper', 'application', '50.00', 39, [], false);
        $this->service($typing, 'KDH-RC-040', 'Application on ₹100 Stamp Paper', 'application', '200.00', 40, [], false);
    }

    private function ensureUnits(): void
    {
        $units = [
            ['abbreviation' => 'txn', 'name' => 'Transactions'],
            ['abbreviation' => 'form', 'name' => 'Forms'],
            ['abbreviation' => 'card', 'name' => 'Cards'],
            ['abbreviation' => 'doc', 'name' => 'Documents'],
            ['abbreviation' => 'application', 'name' => 'Applications'],
        ];

        foreach ($units as $unit) {
            Unit::query()->firstOrCreate(['abbreviation' => $unit['abbreviation']], $unit);
        }
    }

    private function category(
        string $name,
        string $slug,
        int $sortOrder,
        bool $showOnWebsite,
    ): ServiceCategory {
        $category = ServiceCategory::query()->firstOrNew(['slug' => $slug]);

        if (! $category->exists) {
            $category->name = $name;
        }

        $category->sort_order = $sortOrder;
        $category->is_active = true;

        if (! $category->exists || ! $showOnWebsite) {
            $category->show_on_website = $showOnWebsite;
        }

        $category->save();

        return $category;
    }

    /**
     * @param  list<string>  $aliases
     */
    private function service(
        ServiceCategory $category,
        string $code,
        string $name,
        string $unit,
        ?string $price,
        int $sortOrder,
        array $aliases = [],
        ?bool $showOnWebsite = false,
        ?string $description = null,
    ): Service {
        $service = Service::query()->where('code', $code)->first();

        if (! $service) {
            $names = array_values(array_unique([$name, ...$aliases]));
            $service = Service::query()
                ->where('service_category_id', $category->id)
                ->whereIn('name', $names)
                ->first();
        }

        $service ??= new Service;
        $wasExisting = $service->exists;

        $service->service_category_id = $category->id;
        $service->name = $name;
        $service->code = $code;
        $service->unit = $unit;
        $service->default_price = $price;
        $service->sort_order = $sortOrder;
        $service->is_active = true;

        if ($description !== null) {
            $service->description = $description;
        }

        if (! $wasExisting || $showOnWebsite !== null) {
            if (! ($wasExisting && $showOnWebsite === null)) {
                $service->show_on_website = $showOnWebsite ?? $service->show_on_website;
            }
        }

        $service->save();

        return $service;
    }

    /**
     * @param  list<array{name: string, price: string, sort: int}>  $variants
     */
    private function variants(Service $service, array $variants): void
    {
        foreach ($variants as $variant) {
            ServiceVariant::query()->updateOrCreate(
                [
                    'service_id' => $service->id,
                    'name' => $variant['name'],
                ],
                [
                    'unit_price' => $variant['price'],
                    'min_quantity' => 1,
                    'sort_order' => $variant['sort'],
                    'is_active' => true,
                ],
            );
        }
    }
}
