<?php

namespace Database\Seeders;

use App\Models\Workflow;
use App\Models\WorkflowStage;
use Illuminate\Database\Seeder;

class WorkflowSeeder extends Seeder
{
    public function run(): void
    {
        $workflows = [

            /*
            |--------------------------------------------------------------------------
            | Certificate Issuance
            |--------------------------------------------------------------------------
            */

            [
                'key' => 'certificate-issuance',
                'display_name' => 'Certificate Issuance',

                'stages' => [
                    'trm-signoff',
                    'exam-manager-review',
                    'quality-review',
                    'accountable-signoff',
                ],
            ],

            /*
            |--------------------------------------------------------------------------
            | TRO Generation
            |--------------------------------------------------------------------------
            */

            [
                'key' => 'tro-generation',
                'display_name' => 'TRO Generation',

                'stages' => [
                    'trm-signoff',
                    'exam-manager-review',
                    'quality-review',
                    'accountable-signoff',
                ],
            ],

            /*
            |--------------------------------------------------------------------------
            | Exam Results Signoff
            |--------------------------------------------------------------------------
            */

            [
                'key' => 'exam-results-signoff',
                'display_name' => 'Exam Results Signoff',

                'stages' => [
                    'invigilator-sign',
                    'exam-manager-review',
                    'quality-review',
                    'accountable-signoff',
                ],
            ],

            /*
            |--------------------------------------------------------------------------
            | Practical Assessment Signoff
            |--------------------------------------------------------------------------
            */

            [
                'key' => 'practical-assessment-signoff',
                'display_name' => 'Practical Assessment Signoff',

                'stages' => [
                    'assessor-sign',
                    'trm-review',
                    'quality-review',
                    'accountable-signoff',
                ],
            ],

            /*
            |--------------------------------------------------------------------------
            | Attendance Signoff
            |--------------------------------------------------------------------------
            */

            [
                'key' => 'attendance-signoff',
                'display_name' => 'Attendance Signoff',

                'stages' => [
                    'instructor-sign',
                    'trm-review',
                    'quality-review',
                    'accountable-signoff',
                ],
            ],

            /*
            |--------------------------------------------------------------------------
            | Instructor Leave Approval
            |--------------------------------------------------------------------------
            */

            [
                'key' => 'instructor-leave-approval',
                'display_name' => 'Instructor Leave Approval',

                'stages' => [
                    'trm',
                    'quality',
                ],
            ],

        ];

        /*
        |--------------------------------------------------------------------------
        | Create workflows and stages
        |--------------------------------------------------------------------------
        */

        foreach ($workflows as $workflowData) {

            $workflow = Workflow::create([
                'key' => $workflowData['key'],
                'display_name' => $workflowData['display_name'],
            ]);

            foreach ($workflowData['stages'] as $index => $stageKey) {

                WorkflowStage::create([
                    'workflow_id' => $workflow->id,

                    'key' => $stageKey,

                    'display_name' => str($stageKey)
                        ->replace('-', ' ')
                        ->title(),

                    'sequence' => $index + 1,
                ]);
            }
        }
    }
}