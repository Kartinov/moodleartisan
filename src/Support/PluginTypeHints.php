<?php

declare(strict_types=1);

namespace MoodleArtisan\Support;

/**
 * Core base-class and reference-plugin hints for Tier 3 generic & subplugin types.
 */
final class PluginTypeHints
{
    /**
     * @var array<string, array{contract: string, example: string, notes: string}>
     */
    private const array HINTS = [
        'aiplacement' => [
            'contract' => '\core_ai\placement (classes/placement.php)',
            'example' => 'public/ai/placement/courseassist',
            'notes' => 'Define placement actions in get_action_list() and declare capabilities in db/access.php.',
        ],
        'aiprovider' => [
            'contract' => '\core_ai\provider (classes/provider.php)',
            'example' => 'public/ai/provider/openai',
            'notes' => 'Implement action processors under classes/process_*.php and register supported actions.',
        ],
        'antivirus' => [
            'contract' => '\core\antivirus\scanner (classes/scanner.php)',
            'example' => 'public/lib/antivirus/clamav',
            'notes' => 'Implement scan_file() and is_configured() returning SCAN_RESULT_* constants.',
        ],
        'auth' => [
            'contract' => '\auth_plugin_base (auth.php)',
            'example' => 'public/auth/manual',
            'notes' => 'Implement class auth_plugin_<name> extending auth_plugin_base with user_login().',
        ],
        'availability' => [
            'contract' => '\core_availability\condition & \core_availability\frontend',
            'example' => 'public/availability/condition/date',
            'notes' => 'Provide classes/condition.php, classes/frontend.php, and title/description lang strings.',
        ],
        'cachelock' => [
            'contract' => '\cache_lock_interface (lib.php)',
            'example' => 'public/cache/locks/file',
            'notes' => 'Implement lock(), unlock(), and check_state() for MUC cache locking.',
        ],
        'cachestore' => [
            'contract' => '\cache_store (lib.php)',
            'example' => 'public/cache/stores/file',
            'notes' => 'Implement get(), get_many(), set(), set_many(), delete(), and purge().',
        ],
        'calendartype' => [
            'contract' => '\core_calendar\type_base (classes/structure.php)',
            'example' => 'public/calendar/type/gregorian',
            'notes' => 'Implement calendar date conversion and formatting methods.',
        ],
        'communication' => [
            'contract' => '\core_communication\communication_provider (classes/communication_feature.php)',
            'example' => 'public/communication/provider/matrix',
            'notes' => 'Implement room/user sync feature interfaces required by your provider.',
        ],
        'contenttype' => [
            'contract' => '\core_contentbank\contenttype & \core_contentbank\content',
            'example' => 'public/contentbank/contenttype/h5p',
            'notes' => 'Register supported extensions and content rendering.',
        ],
        'coursereport' => [
            'contract' => 'Legacy course report directory (prefer top-level "report" type)',
            'example' => 'public/report/outline',
            'notes' => 'Consider using the "report" plugin type for new Moodle 5.3 course reports.',
        ],
        'customfield' => [
            'contract' => '\core_customfield\field_controller & \core_customfield\data_controller',
            'example' => 'public/customfield/field/text',
            'notes' => 'Define field configuration form and instance data storage/export.',
        ],
        'dataformat' => [
            'contract' => '\core\dataformat\base (classes/writer.php)',
            'example' => 'public/dataformat/csv',
            'notes' => 'Implement write_header(), write_record(), and write_footer().',
        ],
        'editor' => [
            'contract' => '\texteditor (lib.php)',
            'example' => 'public/lib/editor/tiny',
            'notes' => 'To add buttons to TinyMCE, create a "tiny" subplugin instead of a full editor.',
        ],
        'enrol' => [
            'contract' => '\enrol_plugin (lib.php)',
            'example' => 'public/enrol/manual',
            'notes' => 'Implement class enrol_<name>_plugin extending enrol_plugin.',
        ],
        'fileconverter' => [
            'contract' => '\core_files\converter_interface (classes/converter.php)',
            'example' => 'public/files/converter/unoconv',
            'notes' => 'Implement start_document_conversion() and supports().',
        ],
        'filter' => [
            'contract' => '\core_filters\text_filter (classes/text_filter.php)',
            'example' => 'public/filter/urltolink',
            'notes' => 'Use modern namespaced classes/text_filter.php (not legacy filter.php) and define filtername string.',
        ],
        'format' => [
            'contract' => '\core_courseformat\base (lib.php)',
            'example' => 'public/course/format/topics',
            'notes' => 'Implement class format_<name> extending \core_courseformat\base and define sectionname string.',
        ],
        'gradeexport' => [
            'contract' => '\grade_export (grade_export_<name>.php)',
            'example' => 'public/grade/export/txt',
            'notes' => 'Implement print_grades() and gradeexport/<name>:view capability.',
        ],
        'gradeimport' => [
            'contract' => 'Grade import entrypoint (index.php + mform)',
            'example' => 'public/grade/import/csv',
            'notes' => 'Define gradeimport/<name>:view capability and CSV/source mapper.',
        ],
        'gradepenalty' => [
            'contract' => '\core_grades\penalty_calculator (classes/penalty_calculator.php)',
            'example' => 'public/grade/penalty/duedate',
            'notes' => 'Implement Moodle 5.x grade penalty calculation hooks.',
        ],
        'gradereport' => [
            'contract' => '\grade_report (lib.php + index.php)',
            'example' => 'public/grade/report/user',
            'notes' => 'Implement init() and process_data() with gradereport/<name>:view capability.',
        ],
        'gradingform' => [
            'contract' => '\gradingform_controller & \gradingform_instance (lib.php)',
            'example' => 'public/grade/grading/form/rubric',
            'notes' => 'Advanced grading method used inside Assignment and other gradable modules.',
        ],
        'h5plib' => [
            'contract' => 'H5P framework library package',
            'example' => 'public/h5p/h5plib/v127',
            'notes' => 'Bundles specific H5P PHP core library version.',
        ],
        'media' => [
            'contract' => '\core_media_player_native (classes/plugin.php)',
            'example' => 'public/media/player/videojs',
            'notes' => 'Implement embed(), get_supported_extensions(), and get_rank().',
        ],
        'message' => [
            'contract' => '\message_output (message_output_<name>.php)',
            'example' => 'public/message/output/email',
            'notes' => 'Implement send_message(), config_form(), process_form(), and load_data().',
        ],
        'mlbackend' => [
            'contract' => '\core_analytics\predictor (classes/processor.php)',
            'example' => 'public/lib/mlbackend/php',
            'notes' => 'Implement train_classification(), classify(), and evaluate_classification().',
        ],
        'paygw' => [
            'contract' => '\core_payment\gateway (classes/gateway.php)',
            'example' => 'public/payment/gateway/paypal',
            'notes' => 'Define get_supported_currencies(), gatewayname/gatewaydescription strings, and payment routes.',
        ],
        'plagiarism' => [
            'contract' => '\plagiarism_plugin (lib.php)',
            'example' => 'public/plagiarism',
            'notes' => 'Implement plagiarism_plugin_<name> and hook into module form/submission callbacks.',
        ],
        'portfolio' => [
            'contract' => '\portfolio_plugin_push_base or \portfolio_plugin_pull_base (lib.php)',
            'example' => 'public/portfolio/download',
            'notes' => 'Implement expected_time(), prepare_package(), and send_package().',
        ],
        'profilefield' => [
            'contract' => '\profile_field_base & \profile_define_base (field.class.php + define.class.php)',
            'example' => 'public/user/profile/field/text',
            'notes' => 'Implement custom user profile field rendering and validation.',
        ],
        'qbank' => [
            'contract' => '\core_question\local\bank\plugin_features_base (classes/plugin_feature.php)',
            'example' => 'public/question/bank/comment',
            'notes' => 'Add columns, bulk actions, or navigation nodes to the Moodle Question Bank.',
        ],
        'qbehaviour' => [
            'contract' => '\question_behaviour (behaviour.php + behaviourtype.php)',
            'example' => 'public/question/behaviour/deferredfeedback',
            'notes' => 'Define question attempt interaction lifecycle.',
        ],
        'qformat' => [
            'contract' => '\qformat_default (format.php)',
            'example' => 'public/question/format/gift',
            'notes' => 'Implement provide_import() / provide_export() and parser methods.',
        ],
        'qtype' => [
            'contract' => '\question_type, \question_definition, \question_edit_form, \qtype_renderer',
            'example' => 'public/question/type/shortanswer',
            'notes' => 'Note: plugin name "random" is explicitly forbidden in Moodle 5.3.',
        ],
        'repository' => [
            'contract' => '\repository (lib.php)',
            'example' => 'public/repository/upload',
            'notes' => 'Implement get_listing() and repository/<name>:view capability.',
        ],
        'search' => [
            'contract' => '\core_search\engine (classes/engine.php)',
            'example' => 'public/search/engine/simpledb',
            'notes' => 'Implement add_document(), execute_query(), and delete().',
        ],
        'smsgateway' => [
            'contract' => '\core_sms\gateway (classes/gateway.php)',
            'example' => 'public/sms/gateway/aws',
            'notes' => 'Implement send() and get_send_priority() for Moodle SMS subsystem.',
        ],
        'webservice' => [
            'contract' => '\webservice_base_server (locallib.php + server.php)',
            'example' => 'public/webservice/rest',
            'notes' => 'For new JSON endpoints, prefer Moodle 5.3 native REST v2 routes (classes/route/api/) instead.',
        ],
        'tiny' => [
            'contract' => '\editor_tiny\plugininfo (classes/plugininfo.php) + AMD module',
            'example' => 'public/lib/editor/tiny/plugins/h5p',
            'notes' => 'Implement plugin_with_buttons / plugin_with_menuitems / plugin_with_configuration as needed.',
        ],
        'assignsubmission' => [
            'contract' => '\assign_submission_plugin (locallib.php)',
            'example' => 'public/mod/assign/submission/onlinetext',
            'notes' => 'Implement get_name(), get_form_elements(), and save().',
        ],
        'assignfeedback' => [
            'contract' => '\assign_feedback_plugin (locallib.php)',
            'example' => 'public/mod/assign/feedback/comments',
            'notes' => 'Implement get_name(), get_form_elements_for_user(), and save().',
        ],
        'logstore' => [
            'contract' => '\tool_log\log\writer (classes/log/store.php)',
            'example' => 'public/admin/tool/log/store/standard',
            'notes' => 'Implement event buffering and write() using \tool_log\helper\buffered_writer.',
        ],
        'factor' => [
            'contract' => '\tool_mfa\local\factor\object_factor_base (classes/factor.php)',
            'example' => 'public/admin/tool/mfa/factor/email',
            'notes' => 'Implement MFA verification challenge and setup form.',
        ],
        'quizaccess' => [
            'contract' => '\mod_quiz\local\access_rule_base (rule.php)',
            'example' => 'public/mod/quiz/accessrule/password',
            'notes' => 'Implement make() and prevent_access() for Quiz access checks.',
        ],
    ];

    /**
     * @return array{contract: string, example: string, notes: string}
     */
    public static function forType(string $type): array
    {
        return self::HINTS[$type] ?? [
            'contract' => 'Inspect the parent subsystem or peer plugins in Moodle core',
            'example' => 'Search public/ for existing "' . $type . '" plugins',
            'notes' => 'Keep Moodle contract classes thin and delegate business logic & $DB queries to classes/service/*.php.',
        ];
    }
}
