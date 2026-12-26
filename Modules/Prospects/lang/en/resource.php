<?php

return [
    'model_label' => 'Prospect',
    'plural_model_label' => 'Prospects',
    'navigation_group' => 'Growth & Acquisition',

    'tabs' => [
        'real_prospects' => 'Real Prospects',
        'testers' => 'Testers (Management)',
        'all' => 'All',
    ],

    'sections' => [
        'contact_history' => 'Contact history',
        'club_info' => 'Club Information',
        'marketing_targets' => 'Marketing Targets',
        'sync_details' => 'Sync Details',
        'logs' => 'Logs / Events',
        'logs_desc' => 'Detailed view of events during execution.',
        'mailing_details' => 'Mailing Details',
        'mail_details' => 'Mailing Details',
        'snapshot' => 'Snapshot',
        'snapshot_desc' => 'Exact content of the sent email.',
        'campaign_summary' => 'Campaign Summary',
        'recipients' => 'Recipients',
    ],

    'fields' => [
        'last_contacted_at' => 'Last contact',
        'contacted' => 'Contacted',
        'name' => 'Club Name',
        'region' => 'Region',
        'federation' => 'Federation',
        'language' => 'Language',
        'contact_person' => 'Secretary / Contact Person',
        'channel' => 'Channel',
        'website' => 'Website',
        'vat_number' => 'VAT Number',
        'cafca_id' => 'CAFCA Relation ID',
        'locations' => 'Locations',
        'contact_type' => 'Contact Type',
        'contact_name' => 'Contact Name',
        'email' => 'Email',
        'phone' => 'Phone Number',
        'address' => 'Address',
        'logo' => 'Logo',
        'has_email' => 'Has Email Address',
        'locations_count' => 'Locations',
        'command' => 'Command',
        'status' => 'Status',
        'started_by' => 'Started by',
        'logged_by' => 'Logged by',
        'items' => 'Items',
        'started_at' => 'Started at',
        'finished_at' => 'Finished at',
        'total_items' => 'Total items processed',
        'last_activity' => 'Last Activity',
        'prospect' => 'Prospect',
        'template' => 'Template / Campaign',
        'sent_at' => 'Sent at',
        'error_message' => 'Error Message',
        'subject' => 'Subject',
        'body' => 'Content',
        'type_sport' => 'Sport Type',
        'description' => 'Description / Objective',
        'total_count' => 'Total',
        'success_count' => 'Success',
        'failed_count' => 'Failed',
        'skipped_count' => 'Skipped',
        'unsubscribed_at' => 'Subscription Status',
        'is_tester' => 'Tester (Test Environment)',
        'is_tester_helper' => 'Mark as test prospect for management',
        'tester' => 'Tester',
    ],

    'options' => [
        'contact_directions' => [
            'inbound' => 'Inbound (they contacted us)',
            'outbound' => 'Outbound (we contacted them)',
        ],
        'contact_methods' => [
            'phone' => 'Phone',
            'email' => 'Email',
            'in_person' => 'In person',
            'website_form' => 'Website form',
            'other' => 'Other',
        ],
        'contact_status' => [
            'contacted' => 'Contacted',
            'not_contacted' => 'Not contacted',
            'never' => 'Never',
        ],
        'contact_types' => [
            'headquarters' => 'Headquarters',
            'stadium' => 'Stadium',
            'venue_name' => 'Venue Name',
            'club_house' => 'Clubhouse',
            'contact_person' => 'Contact Person',
            'other' => 'Other',
        ],
        'languages' => [
            'nl' => 'Dutch',
            'fr' => 'French',
            'en' => 'English',
            'de' => 'German',
        ],
        'status' => [
            'pending' => 'Queued...',
            'running' => 'Running...',
            'completed' => 'Completed',
            'failed' => 'Failed',
            'sent' => 'Sent',
            'skipped' => 'Skipped (No email)',
            'active' => 'Active',
            'unsubscribed' => 'Unsubscribed',
            'all' => 'All',
        ],
        'sport_types' => [
            'football_club' => 'Football',
            'athletics_club' => 'Athletics',
            'tennis_padel_club' => 'Tennis & Padel',
            'hockey_club' => 'Hockey',
            'table_tennis_club' => 'Table tennis',
            'sports_infrastructure' => 'Sports infrastructure',
        ],
    ],

    'actions' => [
        'mark_contacted' => [
            'label' => 'Log contact',
            'form' => [
                'contacted_at' => 'Date and time',
                'direction' => 'Direction',
                'method' => 'Method',
                'note' => 'Note',
            ],
        ],
        'remove_contact' => [
            'label' => 'Remove contact entry',
            'form' => [
                'entry' => 'Entry to remove',
            ],
            'confirm' => 'Only the selected entry is removed. The other contact entries stay untouched.',
        ],
        'execute_campaign' => [
            'label' => 'Start Mailing Campaign',
            'view_campaign' => 'View campaign',
            'form' => [
                'template' => 'Choose Email Template',
                'description' => 'Campaign Description',
                'description_placeholder' => 'e.g.: Fair follow-up or New catalog introduction...',
            ],
        ],
        'sync_master' => [
            'label' => 'Sync All (Master)',
        ],
        'individual_sync' => [
            'label' => 'Individual Sync',
            'rbfa' => 'Sync RBFA (Football)',
            'lbfa' => 'Sync LBFA (Athletics FR)',
            'val' => 'Sync VAL (Athletics NL)',
            'hockey' => 'Sync Hockey (VHL/LFH)',
            'tpv' => 'Sync Tennis & Padel (TPV)',
            'aft' => 'Sync AFT (Tennis FR)',
        ],
        'apply_filters' => 'Apply Filters',
        'mark_failed' => [
            'label' => 'Mark as Failed',
        ],
        'mark_completed' => [
            'label' => 'Mark as Completed',
        ],
        'back_to_list' => 'Back to List',
    ],

    'notifications' => [
        'contact_logged' => [
            'title' => 'Contact logged',
        ],
        'contact_removed' => [
            'title' => 'Contact entry removed',
        ],
        'no_prospects_selected' => [
            'title' => 'No prospects selected',
            'body' => 'Please select at least one prospect to start the mailing.',
        ],
        'all_prospects_unsubscribed' => [
            'title' => 'All selected prospects are unsubscribed',
            'body' => 'None of the selected prospects can receive emails. Remove them from the suppression list first.',
        ],
        'campaign_started' => [
            'title' => 'Sending in the background',
            'body' => 'Sending :count emails in the background. You can keep working; we will let you know when it finishes.',
        ],
        'campaign_sent_to_review' => [
            'title' => 'Campaign Sent for Review',
            'body' => 'The campaign was created and sent for review. An approver must approve it before it is sent.',
        ],
        'campaign_template_invalid' => [
            'title' => 'Campaign Not Created',
            'body' => ':reason',
        ],
        'partial_skip' => [
            'title' => 'Campaign Started',
            'body' => 'Attention: :unsubscribed of the :total selected prospects are unsubscribed and will be skipped.',
        ],
        'master_sync_started' => [
            'title' => 'Master Sync Started',
            'body' => 'All federations are now being synchronized sequentially in the background.',
        ],
        'sync_started' => [
            'title' => 'Synchronization Started',
            'body' => 'Target task :command is running in the background.',
        ],
        'manually_failed' => [
            'title' => 'Status updated to Failed',
        ],
        'manually_completed' => [
            'title' => 'Status updated to Completed',
        ],
        'sync_blocked_master' => [
            'title' => 'Master sync is active',
            'body' => 'Wait for the master sync to finish before triggering an individual sync.',
        ],
        'sync_already_running' => [
            'title' => 'Sync already in progress',
        ],
        'sync_blocked_any' => [
            'title' => 'Syncs already running',
            'body' => 'Wait for all active synchronizations to finish before launching a master sync.',
        ],
        'no_emails_found' => [
            'title' => 'No email addresses found',
            'body' => 'The selected prospects do not have any locations with registered email addresses.',
        ],
        'error_mailer' => 'Error sending campaign via mailer service.',
    ],

    'contact_history' => [
        'empty' => 'No contact has been logged for this prospect yet.',
    ],

    'sync_history' => [
        'model_label' => 'Synchronization',
        'plural_model_label' => 'Sync Management',
        'logs' => [
            'master_requested' => 'Master synchronization requested via panel.',
            'manually_failed' => 'The synchronization was manually marked as FAILED by an administrator.',
            'manually_completed' => 'The synchronization was manually marked as COMPLETED by an administrator.',
        ],
    ],

    'mail_log' => [
        'model_label' => 'Recipient Log',
        'plural_model_label' => 'Recipients',
    ],

    'mail_campaign' => [
        'model_label' => 'Mailing Campaign',
        'plural_model_label' => 'Mail History',
    ],

    'defaults' => [
        'region' => 'Flanders',
    ],

    'unsubscribe' => [
        'link' => 'Unsubscribe',
        'text' => 'No longer want to receive these emails?',
        'success_title' => 'Unsubscribed',
        'success_body' => 'You have been successfully unsubscribed from our mailing list.',
        'confirmation_button' => 'Confirm unsubscribe',
    ],

    // CLA-613 (OPP-023): the call list. Its own block on purpose, not part of
    // 'Prospects' -- these companies are not subscribers and must never be
    // treated as a campaign audience.
    'works_lead' => [
        'navigation' => 'Works leads',
        'model_label' => 'Works lead',
        'plural_model_label' => 'Works leads',
        'no_identifier' => 'No identifier published',
        'beta_tooltip' => 'In development (BETA). The data and the promotion step may still change. :count companies on the list.',
        'boundary_notice' => 'These companies are not campaign subscribers and never opted in. This is a call list: contractors, architects and engineers who have just won a contract. Promote a lead to a prospect before contacting them.',
        'actions' => [
            'promote' => 'Promote to prospect',
            'promote_heading' => 'Add this company as a prospect?',
            'promote_confirmation' => 'This stores the winning party\'s contact person — name, email address and phone number — from the tender documents into the CRM. Do it only if you intend to get in touch. The provenance (which contract, when it was read, by whom) is recorded.',
            'promote_confirm' => 'Yes, add as prospect',
            'promoted' => 'Added as a prospect',
            'promoted_from' => 'Contact details read from contract :award.',
            'promote_failed' => 'Promotion failed',
            'view_contract' => 'View contract',
            'close' => 'Close',
            'view_on_ted' => 'View this contract on TED',
            'view_on_ted_help' => 'The source: the notice as TED publishes it.',
            'language_help' => 'Emails to this company go out in this language — the prospect\'s, not the system\'s.',
        ],
        'sections' => [
            'company' => 'Company',
            'projects' => 'Contracts won',
            'boundary' => 'Separation from prospects',
        ],
        'fields' => [
            'company_name' => 'Company',
            'company_identifier' => 'Identifier',
            'country' => 'Country',
            'projects_count' => 'Contracts',
            'first_seen_at' => 'First seen',
            'last_seen_at' => 'Last seen',
            'publication_number' => 'Publication number',
            'title' => 'Contract',
            'buyer' => 'Buyer',
            'value' => 'Value',
            'published_at' => 'Published',
            'cpv_codes' => 'CPV codes',
            'observed_at' => 'Read at',
        ],
    ],
];
