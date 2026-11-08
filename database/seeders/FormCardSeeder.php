<?php

namespace Database\Seeders;

use App\Models\Admin\FormCard;
use Illuminate\Database\Seeder;

class FormCardSeeder extends Seeder
{
    public function run(): void
    {
        $schoolForms = [
            [
                'code'        => 'SF1',
                'name'        => 'School Register Report',
                'description' => 'A register of all learners enrolled in the school, including personal data and enrollment status. Used as the official enrollment record for the school year.',
                'icon_name'   => 'campus',
                'category'    => FormCard::CATEGORY_SCHOOL_FORMS,
            ],
            [
                'code'        => 'SF2',
                'name'        => 'Daily Attendance Report',
                'description' => 'Monthly summary of daily learner attendance per section.',
                'icon_name'   => 'attendance',
                'category'    => FormCard::CATEGORY_SCHOOL_FORMS,
            ],
            [
                'code'        => 'SF3',
                'name'        => 'Books Issued and Returned',
                'description' => 'Tracks textbooks and instructional materials issued to learners.',
                'icon_name'   => 'book',
                'category'    => FormCard::CATEGORY_SCHOOL_FORMS,
            ],
            [
                'code'        => 'SF4',
                'name'        => 'Monthly Movement Report',
                'description' => 'Records learner enrollment changes throughout the school year.',
                'icon_name'   => 'calendar',
                'category'    => FormCard::CATEGORY_SCHOOL_FORMS,
            ],
            [
                'code'        => 'SF5',
                'name'        => 'Promotion Report',
                'description' => 'End-of-year report on learner promotions, retention, and dropouts.',
                'icon_name'   => 'promotion',
                'category'    => FormCard::CATEGORY_SCHOOL_FORMS,
            ],
            [
                'code'        => 'SF6',
                'name'        => 'Summarized Report on Promotion',
                'description' => 'Consolidated school-wide summary of promotion outcomes.',
                'icon_name'   => 'summary',
                'category'    => FormCard::CATEGORY_SCHOOL_FORMS,
            ],
            [
                'code'        => 'SF7',
                'name'        => 'School Personnel List',
                'description' => 'Report of all teaching and non-teaching personnel, including position, status, and assignments.',
                'icon_name'   => 'users',
                'category'    => FormCard::CATEGORY_SCHOOL_FORMS,
            ],
            [
                'code'        => 'SF8',
                'name'        => "Learner's Basic Health Profile",
                'description' => 'Basic health and nutritional data for each enrolled learner.',
                'icon_name'   => 'health',
                'category'    => FormCard::CATEGORY_SCHOOL_FORMS,
            ],
            [
                'code'        => 'SF9',
                'name'        => 'Learner Progress Report Card',
                'description' => 'Official report card showing quarterly grades and remarks.',
                'icon_name'   => 'clipboard',
                'category'    => FormCard::CATEGORY_SCHOOL_FORMS,
            ],
            [
                'code'        => 'SF10',
                'name'        => 'Permanent Academic Record',
                'description' => 'Cumulative academic record retained permanently by the school.',
                'icon_name'   => 'academic',
                'category'    => FormCard::CATEGORY_SCHOOL_FORMS,
            ],
        ];

        $adminForms = [
            [
                'code'        => 'DTR',
                'name'        => 'Biometrics and DTR',
                'description' => 'Personnel biometrics and daily time record documents.',
                'icon_name'   => 'Fingerprint',
                'category'    => FormCard::CATEGORY_ADMIN_FORMS,
            ],
            [
                'code'        => 'ACR',
                'name'        => 'Activity Completion Report',
                'description' => 'Report used to document completed school activities.',
                'icon_name'   => 'ClipboardCheck',
                'category'    => FormCard::CATEGORY_ADMIN_FORMS,
            ],
            [
                'code'        => 'TO',
                'name'        => 'Travel Order',
                'description' => 'Authorization and location details for official travel.',
                'icon_name'   => 'Plane',
                'category'    => FormCard::CATEGORY_ADMIN_FORMS,
            ],
            [
                'code'        => 'LF',
                'name'        => 'Leave Form',
                'description' => 'Application form for employee leave requests.',
                'icon_name'   => 'CalendarDays',
                'category'    => FormCard::CATEGORY_ADMIN_FORMS,
            ],
            [
                'code'        => 'SO',
                'name'        => 'Special Order',
                'description' => 'Request and authorization for required services.',
                'icon_name'   => 'FileText',
                'category'    => FormCard::CATEGORY_ADMIN_FORMS,
            ],
            [
                'code'        => 'TRANSMITTAL',
                'name'        => 'Transmittal',
                'description' => 'Covers district and division transmittal for document routing.',
                'icon_name'   => 'Send',
                'category'    => FormCard::CATEGORY_ADMIN_FORMS,
            ],
            [
                'code'        => 'SNSED',
                'name'        => 'Nationwide Simultaneous Earthquake Drill',
                'description' => 'Nationwide Simultaneous Earthquake Drill documentation.',
                'icon_name'   => 'Megaphone',
                'category'    => FormCard::CATEGORY_ADMIN_FORMS,
            ],
            [
                'code'        => 'DPDS',
                'name'        => 'DepED Partnership Database System',
                'description' => 'Records and manages school partnerships and stakeholder contributions.',
                'icon_name'   => 'Database',
                'category'    => FormCard::CATEGORY_ADMIN_FORMS,
            ],
            [
                'code'        => 'SBFP',
                'name'        => 'SBFP – School-Based Feeding Program',
                'description' => 'School-Based Feeding Program documentation, beneficiary records, and related reports.',
                'icon_name'   => 'Apple',
                'category'    => FormCard::CATEGORY_ADMIN_FORMS,
            ],
        ];

        foreach (array_merge($schoolForms, $adminForms) as $data) {
            FormCard::updateOrCreate(
                ['code' => $data['code']],
                $data
            );
        }
    }
}
