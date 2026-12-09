<?php

namespace Database\Seeders;

use App\Enums\ServiceGuideStatus;
use App\Models\Service;
use App\Models\ServiceGuide;
use Illuminate\Database\Seeder;

/**
 * Curated operator guides sourced from the official portals stored with each record.
 * Existing records are never overwritten, so admin corrections survive repeat runs.
 */
class ServiceGuideSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->guides() as $guide) {
            $serviceCode = $guide['service_code'];
            unset($guide['service_code']);

            ServiceGuide::query()->firstOrCreate(
                ['slug' => $guide['slug']],
                ['service_id' => $serviceCode ? Service::query()->where('code', $serviceCode)->value('id') : null, ...$guide],
            );
        }
    }

    /** @return list<array<string, mixed>> */
    private function guides(): array
    {
        $verifiedAt = '2026-12-09 12:00:00';

        return [
            [
                'service_code' => 'KDH-RC-027',
                'title' => 'Ayushman Bharat card — senior citizens 70+',
                'slug' => 'ayushman-bharat-card-senior-citizens-70-plus',
                'aliases' => ['Ayushman card', 'PM-JAY', 'Ayushman Vay Vandana'],
                'search_keywords' => ['health card', '70 plus', 'आयुष्मान कार्ड'],
                'category' => 'Health',
                'state_scope' => 'All India',
                'summary' => 'Enrolment guidance for the AB PM-JAY benefit available to Indian senior citizens aged 70 or above.',
                'eligibility' => ['Indian citizen aged 70 or above as recorded in Aadhaar', 'No income limit for this 70+ benefit'],
                'documents_required' => ['Aadhaar card'],
                'customer_details_required' => ['Aadhaar-linked mobile number for e-KYC', 'Details of other family members aged 70+ when adding members'],
                'process_steps' => ['Open the official beneficiary portal or Ayushman App', 'Complete Aadhaar e-KYC', 'Confirm family details and submit enrolment', 'Download the issued Ayushman card'],
                'official_links' => [['label' => 'PM-JAY beneficiary portal', 'url' => 'https://beneficiary.nha.gov.in/']],
                'official_fee' => null,
                'notes' => 'This guide covers the nationally announced 70+ benefit. For other applicants, check eligibility in the official beneficiary portal rather than assuming eligibility.',
                'source_urls' => ['https://nha.gov.in/img/resources/English_FAQs_related_to_the_benefits_for_senior_citizens.pdf', 'https://beneficiary.nha.gov.in/'],
                'last_verified_at' => $verifiedAt,
                'verification_status' => ServiceGuideStatus::Verified,
                'is_active' => true,
            ],
            [
                'service_code' => null,
                'title' => 'ABHA health account',
                'slug' => 'abha-health-account',
                'aliases' => ['ABHA', 'Health ID', 'Ayushman Bharat Health Account'],
                'search_keywords' => ['digital health', 'health records', 'आभा'],
                'category' => 'Health',
                'state_scope' => 'All India',
                'summary' => 'Creates a digital health account number for accessing and consent-based sharing of health records.',
                'eligibility' => ['Anyone can register'],
                'documents_required' => ['Aadhaar number', 'Mobile number'],
                'customer_details_required' => ['Aadhaar-linked mobile number for the quickest OTP flow', 'Preferred ABHA address'],
                'process_steps' => ['Open the official ABHA portal', 'Choose the Aadhaar or available KYC route', 'Complete identity verification', 'Choose an ABHA address and download the card'],
                'official_links' => [['label' => 'Create or manage ABHA', 'url' => 'https://abha.abdm.gov.in/abha/v3/']],
                'official_fee' => null,
                'notes' => 'Do not request or retain health records without the customer’s explicit consent.',
                'source_urls' => ['https://abdm.gov.in/strapicms/uploads/ABHA_POCKET_SIZE_final_62e3dbc0fc.pdf', 'https://abha.abdm.gov.in/abha/v3/'],
                'last_verified_at' => $verifiedAt,
                'verification_status' => ServiceGuideStatus::Verified,
                'is_active' => true,
            ],
            [
                'service_code' => null,
                'title' => 'e-Shram registration',
                'slug' => 'e-shram-registration',
                'aliases' => ['eShram', 'Shram card', 'UAN card'],
                'search_keywords' => ['unorganised worker', 'labour card', 'ई-श्रम'],
                'category' => 'Labour',
                'state_scope' => 'All India',
                'summary' => 'Registers eligible unorganised workers in the national e-Shram database and issues a 12-digit UAN.',
                'eligibility' => ['Unorganised worker aged 16 or above', 'Not a member of EPFO, ESIC or government-funded NPS'],
                'documents_required' => ['Aadhaar number', 'Aadhaar-linked mobile number', 'Savings bank account number with IFSC'],
                'customer_details_required' => ['Occupation and work details', 'Current address', 'Education and skill details', 'Nominee details where requested'],
                'process_steps' => ['Open the official e-Shram portal', 'Start registration and complete Aadhaar authentication', 'Enter personal, occupation and bank details', 'Review, submit and download the UAN card'],
                'official_links' => [['label' => 'e-Shram portal', 'url' => 'https://eshram.gov.in/']],
                'official_fee' => null,
                'notes' => 'A worker without an Aadhaar-linked mobile can use biometric authentication at an authorised assistance centre.',
                'source_urls' => ['https://eshram.gov.in/faqs', 'https://www.eshram.gov.in/e-shram-objectives'],
                'last_verified_at' => $verifiedAt,
                'verification_status' => ServiceGuideStatus::Verified,
                'is_active' => true,
            ],
            [
                'service_code' => 'KDH-RC-025',
                'title' => 'New voter registration (Form 6)',
                'slug' => 'new-voter-registration-form-6',
                'aliases' => ['Voter ID', 'Form 6', 'new voter card'],
                'search_keywords' => ['election card', 'EPIC', 'मतदार नोंदणी'],
                'category' => 'Identity',
                'state_scope' => 'All India',
                'summary' => 'Form 6 is used to request inclusion as a new voter in the electoral roll for the constituency where the applicant ordinarily resides.',
                'eligibility' => ['Indian citizen eligible for enrolment at the ordinary place of residence', 'Applicant must not already be enrolled in another constituency as a general voter'],
                'documents_required' => ['Recent passport-size colour photograph', 'One accepted date-of-birth proof', 'One accepted ordinary-residence proof'],
                'customer_details_required' => ['Full name in English and the state language', 'Date of birth and gender', 'Complete current address with PIN code', 'Aadhaar number, or declaration that Aadhaar is unavailable', 'Relative details requested in Form 6'],
                'process_steps' => ['Open the Election Commission Voters’ Service Portal', 'Choose new voter registration / Form 6', 'Enter identity and ordinary-residence details', 'Upload the required proofs and submit', 'Keep the reference number to track the application'],
                'official_links' => [['label' => 'Voters’ Service Portal', 'url' => 'https://voters.eci.gov.in/']],
                'official_fee' => null,
                'notes' => 'Use the document lists shown in the current Form 6. Do not reject a customer solely because Aadhaar is unavailable.',
                'source_urls' => ['https://voters.eci.gov.in/formspdf/Form_6_English.pdf', 'https://voters.eci.gov.in/guidelines/Form-6_en.pdf'],
                'last_verified_at' => $verifiedAt,
                'verification_status' => ServiceGuideStatus::Verified,
                'is_active' => true,
            ],
            [
                'service_code' => 'KDH-RC-024',
                'title' => 'Maharashtra 7/12 and 8A land records',
                'slug' => 'maharashtra-7-12-and-8a-land-records',
                'aliases' => ['Satbara', '7/12', '8A', 'Mahabhulekh', 'Bhulekh'],
                'search_keywords' => ['land record', 'property card', 'सातबारा', 'भूमी अभिलेख'],
                'category' => 'Land records',
                'state_scope' => 'Maharashtra',
                'summary' => 'View Maharashtra 7/12, 8A and property-card records or obtain a digitally signed extract for official use.',
                'eligibility' => ['Anyone with the required land-location or holder details can search the public record'],
                'documents_required' => [],
                'customer_details_required' => ['District', 'Taluka', 'Village', 'Survey or Gat number, or holder name', 'Mobile number'],
                'process_steps' => ['Use Mahabhulekh for view-only records', 'Select district, taluka, village and record type', 'Search by survey/Gat number or holder name', 'For an official-use copy, continue to the digitally signed 7/12 portal and complete payment'],
                'official_links' => [
                    ['label' => 'View Mahabhulekh records', 'url' => 'https://bhulekh.mahabhumi.gov.in/'],
                    ['label' => 'Digitally signed 7/12', 'url' => 'https://digitalsatbara.mahabhumi.gov.in/DSLR/'],
                ],
                'official_fee' => '15.00',
                'notes' => 'The free view-only record is not for legal or government use. The Maharashtra portal states that digitally signed extracts are valid for official use.',
                'source_urls' => ['https://bhulekh.mahabhumi.gov.in/', 'https://mahabhumi.gov.in/'],
                'last_verified_at' => $verifiedAt,
                'verification_status' => ServiceGuideStatus::Verified,
                'is_active' => true,
            ],
            [
                'service_code' => 'KDH-RC-036',
                'title' => 'Instant e-PAN for a new individual applicant',
                'slug' => 'instant-e-pan-new-individual-applicant',
                'aliases' => ['PAN card', 'e-PAN', 'instant PAN'],
                'search_keywords' => ['income tax', 'Permanent Account Number', 'पॅन कार्ड'],
                'category' => 'Identity',
                'state_scope' => 'All India',
                'summary' => 'Free Income Tax Department service for an eligible individual who has never been allotted a PAN.',
                'eligibility' => ['Individual not previously allotted a PAN', 'Not a minor', 'Not a representative assessee'],
                'documents_required' => ['Valid Aadhaar with updated KYC', 'Aadhaar-linked active mobile number', 'Access to DigiLocker and an accepted date-of-birth proof available there'],
                'customer_details_required' => ['Aadhaar number', 'Mobile access for OTP', 'DigiLocker consent for date-of-birth proof'],
                'process_steps' => ['Open the Income Tax e-Filing portal', 'Choose Instant e-PAN and Get New e-PAN', 'Complete Aadhaar OTP authentication', 'Allow the required DigiLocker document', 'Submit and retain the acknowledgement ID', 'Download the issued e-PAN'],
                'official_links' => [['label' => 'Income Tax e-Filing portal', 'url' => 'https://www.incometax.gov.in/iec/foportal/']],
                'official_fee' => '0.00',
                'notes' => 'This is the instant electronic PAN route, not a physical PAN-card application. Existing PAN holders must not apply for another PAN.',
                'source_urls' => ['https://www.incometax.gov.in/iec/foportal/help/all-topics/e-filing-services/instant-e-pan', 'https://www.incometax.gov.in/iec/foportal/help/how-to-generate-instant-e-pan'],
                'last_verified_at' => $verifiedAt,
                'verification_status' => ServiceGuideStatus::Verified,
                'is_active' => true,
            ],
            [
                'service_code' => null,
                'title' => 'MahaDBT applicant registration',
                'slug' => 'mahadbt-applicant-registration',
                'aliases' => ['MahaDBT', 'Aaple Sarkar DBT', 'Maha ID'],
                'search_keywords' => ['scholarship', 'direct benefit transfer', 'महाडीबीटी'],
                'category' => 'Benefits and scholarships',
                'state_scope' => 'Maharashtra',
                'summary' => 'Registers an applicant on Maharashtra’s direct-benefit portal and prepares the profile used to find and apply for eligible schemes.',
                'eligibility' => ['Eligibility depends on the specific scheme selected after registration'],
                'documents_required' => ['Aadhaar for Aadhaar registration, or enrolment and supporting proofs for an available non-Aadhaar route', 'Scheme-specific documents shown by the selected scheme'],
                'customer_details_required' => ['Personal mobile number', 'Email address where available', 'Personal, domicile, income, caste and education details applicable to the scheme', 'Bank account and Aadhaar-bank mapping details where required'],
                'process_steps' => ['Open the current official MahaDBT portal', 'Choose New Applicant Registration', 'Complete Aadhaar authentication or the available alternative registration flow', 'Complete the applicant profile', 'Use Find Eligible Schemes or All Schemes', 'Open the relevant scheme, upload its required documents and submit'],
                'official_links' => [['label' => 'MahaDBT portal', 'url' => 'https://mahadbt.maharashtra.gov.in/']],
                'official_fee' => null,
                'notes' => 'Requirements vary by scheme and academic year. Check the current portal notice and the selected scheme before promising eligibility or a deadline.',
                'source_urls' => ['https://mahadbt.maharashtra.gov.in/home/flow', 'https://mahadbt.maharashtra.gov.in/home/faq'],
                'last_verified_at' => $verifiedAt,
                'verification_status' => ServiceGuideStatus::Verified,
                'is_active' => true,
            ],
        ];
    }
}
