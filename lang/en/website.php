<?php

return [
    'cluster_label' => 'Website',
    'v1_demo_link' => 'View Website V1 (Demo)',
    'safety_pwa_link' => 'Claesen safety',
    'projects' => [
        'label' => 'Project',
        'plural_label' => 'Projects',
        'sections' => [
            'details' => 'Project Details',
            'media' => 'Media',
            'settings' => 'Settings',
            'work_details' => 'Work Details / In Action',
        ],
        'fields' => [
            'title' => 'Title',
            'slug' => 'Slug',
            'category' => 'Category',
            'client' => 'Client',
            'location' => 'Location',
            'year' => 'Year',
            'description' => 'Description',
            'published' => 'Published',
            'featured' => 'Featured',
            'order_index' => 'Order Index',
            'order_index_helper' => 'Determines the position on the website (1 = first, 0 = default or at the bottom).',
            'featured_image' => 'Featured Image',
            'gallery' => 'Gallery',
            'detail_gallery' => 'Detail Gallery',
            'work_story' => 'Project Story',
            'challenge' => 'Challenge',
            'solution' => 'Solution',
            'result' => 'Result',
        ],
    ],
    'pages' => [
        'label' => 'Page',
        'plural_label' => 'Pages',
        'sections' => [
            'content' => 'Content',
            'seo' => 'SEO',
            'settings' => 'Settings',
        ],
        'fields' => [
            'title' => 'Title',
            'slug' => 'Slug',
            'content' => 'Content',
            'meta_description' => 'Meta Description',
            'meta_keywords' => 'Meta Keywords',
            'published' => 'Published',
            'published_at' => 'Published At',
            'order_index' => 'Order Index',
        ],
    ],
    'consultation_requests' => [
        'label' => 'Consultation Request',
        'plural_label' => 'Consultation Requests',
        'sections' => [
            'contact' => 'Contact Information',
            'details' => 'Request Details',
            'management' => 'Internal Management',
            'message' => 'Message',
            'status' => 'Status',
        ],
        'fields' => [
            'name' => 'Name',
            'email' => 'Email',
            'phone' => 'Phone',
            'company' => 'Company',
            'type' => 'Type',
            'project_type' => 'Project Type',
            'message' => 'Message',
            'status' => 'Status',
            'priority' => 'Priority',
            'assigned_to' => 'Assigned To',
            'follow_up_date' => 'Follow-up Date',
            'internal_notes' => 'Internal Notes',
            'tags' => 'Tags',
            'first_response_sla' => 'First response',
        ],
        'categories' => [
            'sport' => 'Sport',
            'industrial' => 'Industrial',
            'public' => 'Public',
        ],
        'types' => [
            'consultation' => 'Consultation',
            'quote' => 'Quote',
            'project' => 'Project',
        ],
        'project_types' => [
            'sport' => 'Sport',
            'industrial' => 'Industrial',
            'public' => 'Public',
            'masts' => 'Masts',
            'other' => 'Other',
        ],
        'status_options' => [
            'new' => 'New',
            'assigned' => 'Assigned',
            'in_progress' => 'In Progress',
            'waiting_client' => 'Waiting on Client',
            'closed' => 'Closed',
            'spam' => 'Spam',
        ],
        'priority_options' => [
            'low' => 'Low',
            'medium' => 'Medium',
            'high' => 'High',
            'urgent' => 'Urgent',
        ],
        'actions' => [
            'export' => 'Export CSV',
            'erase' => 'Erase (GDPR)',
        ],
    ],
    'activities' => [
        'label' => 'Activity',
        'plural_label' => 'Activities',
        'sections' => [
            'general' => 'General',
        ],
        'fields' => [
            'title' => 'Title',
            'type' => 'Type',
            'user' => 'User',
            'date' => 'Date',
            'description' => 'Description',
            'old_value' => 'Old Value',
            'new_value' => 'New Value',
        ],
        'types' => [
            'status_change' => 'Status Change',
            'priority_change' => 'Priority Change',
            'assignment_change' => 'Assignment',
            'follow_up_update' => 'Follow-up Updated',
            'comment' => 'Comment',
            'created' => 'Created',
            'reminder_triggered' => 'Reminder Triggered',
        ],
        'logs' => [
            'created' => 'New consultation request received from :source',
            'status_change' => 'Status changed from :old to :new',
            'priority_change' => 'Priority updated to :priority',
            'assignment_change' => 'Assigned to :user',
            'follow_up_update' => 'Follow-up date set to :date',
            'comment' => 'Internal notes updated',
            'reminder_triggered' => 'Reminder triggered: :title',
        ],
        'notifications' => [
            'new_request_title' => 'New Consultation Request',
            'new_request_body' => ':name has submitted a new request.',
            'reminder_due_title' => 'Reminder Due',
            'reminder_due_body' => ':title — :name',
        ],
    ],
    // WU4: who published, when, and what changed. "What changed" comes from the activity log
    // that already existed, narrowed to everything after the last accepted publication — not
    // from a new hash. See odd/tasks/publish-to-live-website.md.
    'publication_history' => [
        'label' => 'Publications',
        'changes_heading' => 'Changes since the last publication',
        'empty' => 'No publications yet',
        'empty_changes' => 'No changes since the last publication',
        'fields' => [
            'when'           => 'When',
            'who'            => 'Who',
            'event'          => 'What',
            'reason'         => 'Reason',
            'error'          => 'Error',
            'subject'        => 'Part',
            'fields_changed' => 'Changed fields',
        ],
        'events' => [
            'requested' => 'Requested',
            'accepted'  => 'Accepted',
            'failed'    => 'Failed',
        ],
        'subjects' => [
            'sitesetting'  => 'Setting',
            'project'      => 'Project',
            'mediaslot'    => 'Media slot',
            'announcement' => 'Announcement',
        ],
    ],
    'publication' => [
        'status' => [
            'idle'     => 'No changes',
            'pending'  => 'Changes not published',
            'accepted' => 'Publication requested',
            'error'    => 'Publication error',
        ],
        'widget' => [
            'status_label'  => 'Publication Status',
            'last_accepted' => 'Last Request',
            'build_status'  => 'Frontend Build Status',
            'building'      => 'Building...',
            'unreachable'   => 'Unreachable',
            'no_data'       => '—',
            'release'       => 'Release: :release',
        ],
        'actions' => [
            'publish_now'                => 'Publish now',
            'publish_now_confirm_title'  => 'Start publication',
            'publish_now_confirm_body'   => 'This will request a full rebuild of the website. The current version stays live until the build completes.',
            'publish_now_success'        => 'Publication requested',
            'publish_section'                => 'Publish this page',
            'publish_section_confirm_title'  => 'Publish :page',
            'publish_section_confirm_body'   => 'Only the changes of :page will be sent to the website. Changes on the other pages keep their published values for now.',
            'publish_section_confirm_pending' => 'Changes on this page waiting to be published: :count',
            'publish_section_confirm_submit'  => 'Publish :page',
            'publish_section_success'         => 'The publication of :page was requested',
            'publish_section_disabled'        => 'Publishing is disabled in this environment — the website was not updated.',
            'publish_section_no_drift'        => 'Nothing to publish — this page already matches the published site.',
            'publish_section_unverified'      => 'It could not be checked whether anything needed publishing — the publication was requested anyway.',
        ],
    ],
    // CLA-481 (media slots): this block was missing from every language file, so the panel
    // printed `website.media_slots.plural_label` verbatim — including in the cluster's tab
    // bar. The wording follows the code's own vocabulary (a slot is a stable name such as
    // `home.hero` pointing at a project's media) rather than a free interpretation; if the
    // team behind that screen prefers other words, this is what to change.
    'media_slots' => [
        'label' => 'Media slot',
        'plural_label' => 'Media slots',
        'fields' => [
            'slot' => 'Slot',
            'slot_helper' => 'The name the website uses, for example home.hero. Changing it means changing the website too.',
            'media' => 'Media from a project',
            'media_invalid' => 'This media does not belong to a project of this site.',
        ],
    ],

    'page_publication_review' => [
        'label' => 'Page publications',
        'fields' => [
            'page' => 'Page',
            'locale' => 'Locale',
            'status' => 'Status',
            'reviewed_at' => 'Reviewed',
            'reviewed_by' => 'Reviewed by',
        ],
        // The internal vocabulary, in the words of the person approving: the state
        // reads «Reviewed» because the `reviewed_at` column already does, instead of
        // inventing a second word for the same thing.
        'statuses' => [
            'machine' => 'Draft',
            'reviewed' => 'Reviewed',
            'published' => 'Published',
        ],
        // ISO codes mean nothing to the person approving a translation.
        'locales' => [
            'nl' => 'Dutch',
            'fr' => 'French',
            'en' => 'English',
            'de' => 'German',
        ],
        // Copied from the site's own menu (electrobertels-official,
        // src/content/chrome/en.yaml): the names the client already approved for those
        // pages, not names invented by this screen. If they change there, copy them
        // again: the backend does not read that repository.
        'pages' => [
            'home' => 'Home',
            'particulieren' => 'Residential',
            'bedrijven' => 'Business & industry',
            'winkel' => 'Shop',
            'projecten' => 'Projects',
            'over-ons' => 'About us',
            'contact' => 'Contact & quote request',
        // Chrome del panel, no copy del cliente: el contenido legal del sitio sólo
        // existe en nl, así que estas etiquetas son nuestras y por eso se traducen.
            'legal-privacy' => 'Privacy statement',
            'legal-cookies' => 'Cookie policy',
            'legal-terms' => 'Terms and conditions',
        ],

        'actions' => [
            'approve' => 'Approve',
            'publish' => 'Publish',
            'retire' => 'Retire',
            'publish_confirm' => 'This page will become indexable in this locale. Continue?',
            'retire_confirm' => 'This page will stop being indexable in this locale. Continue?',
        ],
        'notifications' => [
            'updated' => 'Publication status updated',
        ],
    ],

    'translation_review' => [
        'label' => 'Translation review',
        'fields' => [
            'subject' => 'Subject',
            'attribute' => 'Field',
            'locale' => 'Locale',
            'status' => 'Status',
            'error' => 'Error',
            'updated_at' => 'Updated',
        ],
        // The seven lifecycle states (documented on TranslationState), in the words of the
        // person approving. «Reviewed» is the word the column already uses, and the same one
        // the page-publication screen uses.
        'statuses' => [
            'missing' => 'Missing',
            'machine' => 'Draft',
            'stale' => 'Outdated',
            'needs_review' => 'Needs review',
            'reviewed' => 'Reviewed',
            'published' => 'Published',
            'failed' => 'Failed',
        ],

        'filters' => [
            'fieldops' => 'FieldOps (catalogs)',
        ],

        'actions' => [
            'edit' => 'Edit',
            'edit_value' => 'Translation (:locale)',
            'approve' => 'Approve',
            'publish' => 'Publish',
            'retranslate' => 'Retranslate (AI)',
            'retranslate_confirm' => 'The approved value will be overwritten by a fresh AI translation and must be approved again. Continue?',
        ],
        'notifications' => [
            'updated' => 'Translation status updated',
            'empty_value' => 'This translation is empty, so it cannot be approved or published. Edit it first.',
            'no_source_text' => 'There is no source text to translate from. Edit the content first.',
            'row_gone' => 'This content no longer exists, so the translation was not saved.',
        ],
    ],

    'announcements' => [
        'label' => 'Announcement',
        'plural_label' => 'Announcements',
        'message_helper' => 'Shown in the current language of this admin view.',
        'starts_at_helper' => 'Empty = active immediately once published.',
        'ends_at_helper' => 'Empty = stays active until manually archived.',
        'sections' => [
            'content' => 'Content',
            'modal' => 'Modal',
            'translation' => 'Translation',
            'cta' => 'Call to action',
            'schedule' => 'Schedule & visibility',
        ],
        'fields' => [
            'type' => 'Type',
            'title' => 'Title',
            'image' => 'Image',
            'cta_label' => 'Button text',
            'cta_url' => 'Button link',
            'cta_new_tab' => 'Open the button link in a new tab',
            'translation_mode' => 'Translation of the announcement',
            'trigger_scroll' => 'Show after scrolling (%)',
            'dismissible' => 'Can be closed',
            'priority' => 'Priority',
        ],
        'type_helper' => 'A bar is a thin notice strip; a modal is a pop-up with a title, image and button.',
        'types' => [
            'bar' => 'Bar',
            'modal' => 'Modal',
        ],
        'title_helper' => 'Shown in the current language of this admin view. Required for a modal.',
        'image_helper' => 'Optional. One image, shown in the modal.',
        'cta_label_helper' => 'Shown in the current language of this admin view. Requires a button link.',
        'cta_url_helper' => 'https://… or mailto:… or a site path such as /contact/. Links to this site itself are stored as paths. Requires button text.',
        'cta_new_tab_helper' => 'Visitors stay on the site: the link opens in a new browser tab.',
        'cta_url_invalid' => 'Enter an http(s) URL, a mailto: address or a site path starting with a single "/".',
        'translation_mode_helper' => 'The announcement is translated by AI into the other site languages when you save. Automatic publishes each translation as soon as it is written; with review, visitors keep seeing the original language for a locale until its translation is approved.',
        'translation_modes' => [
            'auto' => 'Automatic: published right away',
            'review' => 'Review first: visitors see the original language until you approve',
        ],
        'trigger_scroll_helper' => 'Percentage of the page scrolled before the modal appears (0–100).',
        'dismissible_helper' => 'Visitors can close the announcement.',
        'priority_helper' => 'Higher numbers come first when several announcements of the same type are active.',
        'status' => [
            'draft' => 'Draft',
            'published' => 'Published',
            'archived' => 'Archived',
        ],
    ],
    // WU-S2: the split of Site settings into six pages, as the approved prototype declares it.
    // WU-S1: the four groups of the Website submenu, from the prototype. The value has to be the
    // SAME across the items of a group (Filament groups by text), so it resolves in one place.
    // WU-S3: the unsaved-changes bar. It replaces the Save button at the end of the form.
    'settings_bar' => [
        'unsaved'    => 'Unsaved changes',
        'discard'    => 'Discard',
        'save_draft' => 'Save draft',
        'discarded'  => 'Changes discarded',
    ],
    'nav_groups' => [
        'publishing'    => 'Publishing',
        'content'       => 'Content',
        'site_settings' => 'Site settings',
        'inbox'         => 'Inbox',
    ],
    'settings_sections' => [
        'general' => [
            'label' => 'General',
            'description' => 'Legal identity used in the footer, legal pages and search data.',
        ],
        'contact' => [
            'label' => 'Contact',
            'description' => 'Phone, WhatsApp and email shown across the site.',
        ],
        'address' => [
            'label' => 'Address & maps',
            'description' => 'Where the shop is and how visitors find it.',
        ],
        'hours' => [
            'label' => 'Opening hours',
            'description' => 'Weekly schedule shown in the footer and on the contact page.',
        ],
        'social' => [
            'label' => 'Social links',
            'description' => 'Profiles linked from the footer.',
        ],
        'privacy' => [
            'label' => 'Privacy & consent',
            'description' => 'Cookie-dependent embeds and consent tracking.',
        ],
    ],
    'site_settings' => [

        // The address is edited as parts, not as JSON: it is a fixed shape, and a typo
        // inside a JSON blob stays valid JSON, so it slips through.
        'address' => [
            'street' => 'Street and number',
            'postal_code' => 'Postal code',
            'city' => 'City',
            'country_code' => 'Country code (2 letters)',
        ],
        // Opening hours are edited day by day, not as JSON: `hours: null` IS "closed"
        // in the contract, so the switch is derived from it.
        'opening_hours' => [
            'day' => 'Day',
            'closed' => 'Closed',
            'ranges' => 'Opening hours',
            'opens' => 'From',
            'closes' => 'To',
            'add_day' => 'Add a day',
            'add_range' => 'Add a period',
            // The keys are contract data; only the label is translated.
            'days' => [
                'sunday' => 'Sunday',
                'monday' => 'Monday',
                'tuesdayToFriday' => 'Tuesday to Friday',
                'saturday' => 'Saturday',
            ],
        ],
        'label' => 'Site settings',
        'save' => 'Save',
        'saved' => 'Settings saved',
        'fields' => [
            'hours' => 'Opening hours',
            'phone' => 'Phone',
            'email' => 'Email',
            'address' => 'Address',
            'social_links' => 'Social media links (JSON)',
            'legal_name' => 'Legal name',
            'founded_year' => 'Founding year',
            'phone_display' => 'Phone (display)',
            'phone_tel' => 'Phone (tel: link)',
            'whatsapp_display' => 'WhatsApp (display)',
            'whatsapp_url' => 'WhatsApp (URL)',
            'address_structured' => 'Address (structured)',
            'address_country' => 'Country (translatable)',
            'maps_embed_url' => 'Maps embed (URL)',
            'maps_directions_url' => 'Maps directions (URL)',
            'maps_consent_mode' => 'Maps consent',
            'vat_number' => 'VAT number',
            'opening_hours' => 'Opening hours (structured)',
            'contact_consent_version' => 'Contact form consent version',
        ],
        'hints' => [
            'address' => 'Claesen: verbatim string, read unchanged by the Claesen frontend. Do not edit for Electro Bertels.',
            'address_structured' => 'Electro Bertels: structured source — JSON with street, postal_code, city, country_code. The Claesen frontend does not read this field.',
            'founded_year' => 'JSON integer, e.g. 1977',
            'opening_hours' => 'One row per day. "Closed" means no opening hours.',
            'maps_consent_mode' => 'always | on_consent | never',
        ],
    ],
];
