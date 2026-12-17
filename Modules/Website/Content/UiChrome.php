<?php

declare(strict_types=1);

namespace Modules\Website\Content;

/**
 * CLA-798 T8: the used keys of the website's src/lib/i18n/ui.ts, grouped by purpose. Each key is
 * the website's key, so it maps 1:1. Value = max length, or [max length, [placeholders]] when the
 * copy has `{name}` tokens. Max = 1.6 x the longest current value in any locale (min 40); fields
 * over 100 are paragraphs. nl always has a value, so every field is required.
 */
final class UiChrome
{
    /** @var array<string, array<string, int|array{0: int, 1: list<string>}>> */
    public const SECTIONS = [
        'nav' => [
            'nav_sectors' => 40, 'nav_method' => 40, 'nav_projects' => 40, 'nav_knowledge' => 40, 'nav_about' => 40,
            'nav_contact' => 40, 'cta_study' => 50, 'logo_alt' => 40,
        ],
        'footer' => [
            'foot_tag' => 130, 'follow' => 40, 'foot_company' => 40, 'foot_sector_sport' => 40, 'foot_sector_stadions' => 40,
            'foot_sector_industrie' => 40, 'foot_sector_publiek' => 40, 'foot_privacy' => 40, 'foot_warranty' => 40,
        ],
        'a11y' => [
            'a11y_main_nav' => 40, 'a11y_mobile_nav' => 40, 'a11y_menu_open' => 40, 'a11y_menu_close' => 40, 'a11y_lang' => 40,
            'a11y_skip' => 40, 'a11y_new_window' => 60, 'a11y_home' => 70,
        ],
        'announcements' => [
            'announcement_label' => 40, 'announcement_close' => 40, 'announcement_prev' => 40, 'announcement_next' => 40,
            'announcement_pause' => 50, 'announcement_play' => 40,
        ],
        'projects' => [
            'proj_filter_label' => 40, 'proj_filter_all' => 40, 'proj_cat_sport' => 40, 'proj_cat_stad' => 40, 'proj_cat_ind' => 40, 'proj_cat_pub' => 40,
            'proj_count' => [40, ['n', 'total']], 'proj_view_label' => 40, 'proj_view_grid' => 40, 'proj_view_list' => 40,
            'proj_card_cta' => 40, 'proj_empty' => 40, 'lb_label' => 40, 'lb_close' => 40, 'lb_prev' => 40, 'lb_next' => 40,
            'lb_open' => [40, ['n']], 'lb_caption' => [50, ['title', 'n', 'total']],
        ],
        'case' => [
            'case_breadcrumb' => 40, 'case_home' => 40, 'case_projects' => 40, 'case_prev' => [50, ['title']],
            'case_next_aria' => [40, ['title']], 'case_all' => 40, 'case_fact_client' => 40, 'case_fact_location' => 40,
            'case_fact_year' => 40, 'case_fact_sector' => 40, 'case_story' => 40, 'case_challenge' => 40, 'case_solution' => 40,
            'case_result' => 40, 'case_gallery_kicker' => 40, 'case_gallery_title' => 40, 'case_results' => 40,
            'case_next_kicker' => 40, 'case_next_cta' => 40, 'case_similar_a' => 40, 'case_similar_b' => 40,
            'case_similar_text' => 150,
        ],
        'form_quote' => [
            'form_step_type' => 40, 'form_step_timing' => 40, 'form_step_details' => 40, 'form_type_sport' => 40,
            'form_type_stadium' => 40, 'form_type_industry' => 40, 'form_type_public' => 40, 'form_time_asap' => 40,
            'form_time_6m' => 40, 'form_time_later' => 40, 'form_time_explore' => 40, 'form_label_name' => 40, 'form_label_org' => 50,
            'form_label_mail' => 40, 'form_label_phone' => 40, 'form_label_msg' => 50, 'form_ph_msg' => 130, 'form_required_sr' => 40,
            'form_hp_label' => 50, 'form_consent' => [50, ['privacy']], 'form_privacy_link' => 50, 'form_privacy_note' => 110,
            'form_submit' => 40, 'form_sending' => 40, 'form_ok_title' => [40, ['name']], 'form_ok_text' => [220, ['type', 'org']],
            'form_again' => 40, 'form_quote_msg_type' => [40, ['type']], 'form_quote_msg_timing' => [40, ['timing']],
            'form_quote_msg_text' => [40, ['text']],
        ],
        'form_errors' => [
            'form_err_name' => 60, 'form_err_org' => 120, 'form_err_mail' => 110, 'form_err_consent' => 110,
            'form_err_too_long' => [40, ['max']], 'form_err_throttled' => 300, 'form_err_unavailable' => 260,
            'form_err_invalid' => 170,
        ],
        'form_guide' => [
            'form_guide_label' => 40, 'form_guide_ph' => 40, 'form_guide_submit' => 50, 'form_guide_err' => 80,
            'form_guide_ok_title' => 50, 'form_guide_ok_text' => [130, ['email']], 'form_guide_msg' => 150,
        ],
        'tool' => [
            'tool_group_sport' => 40, 'tool_group_level' => 40, 'tool_sport_voetbal' => 40, 'tool_sport_tennis' => 40,
            'tool_sport_hockey' => 40, 'tool_level_iii' => 40, 'tool_level_ii' => 40, 'tool_level_i' => 40, 'tool_level_tv' => 40,
            'tool_r_norm' => 40, 'tool_r_uniform' => 40, 'tool_r_approach' => 40, 'tool_unit_lux' => 50, 'tool_unit_tv' => 60,
            'tool_tv_big' => 40, 'tool_unverified' => 220, 'tool_footnote' => 220, 'tool_source' => 40,
        ],
        'meta' => [
            'meta_home_title' => 90, 'meta_home_desc' => 270, 'meta_projects_title' => 40, 'meta_projects_desc' => 210,
            'meta_contact_title' => 60, 'meta_contact_desc' => 210,
        ],
    ];
}
