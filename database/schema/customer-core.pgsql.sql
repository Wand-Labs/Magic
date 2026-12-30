CREATE TABLE "autonumbers" (
    "id" bigserial,
    "table_name" character varying(64) NOT NULL,
    "column_name" character varying(64) NOT NULL,
    "prefix" character varying(100) NOT NULL DEFAULT ''::character varying,
    "suffix" character varying(100) NOT NULL DEFAULT ''::character varying,
    "last_value" bigint NOT NULL DEFAULT '0'::bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "bank_accounts" (
    "id" bigserial,
    "integration_id" bigint,
    "bank_name" character varying(255),
    "account_number" character varying(64) NOT NULL,
    "iban" character varying(64),
    "currency" character varying(3),
    "name" character varying(255),
    "is_active" boolean NOT NULL DEFAULT true,
    "read_until" date,
    "last_read_at" timestamp(0) without time zone,
    "last_error" text,
    "last_error_at" timestamp(0) without time zone,
    "import_map" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "bank_match_rules" (
    "id" bigserial,
    "name" character varying(255) NOT NULL,
    "meta_id" bigint NOT NULL,
    "reference_field" character varying(64) NOT NULL,
    "amount_field" character varying(64) NOT NULL,
    "set_field" character varying(64) NOT NULL,
    "set_value" character varying(255) NOT NULL,
    "is_active" boolean NOT NULL DEFAULT true,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "bank_transactions" (
    "id" bigserial,
    "bank_account_id" bigint NOT NULL,
    "bank_ref" character varying(64) NOT NULL,
    "posted_at" timestamp(0) without time zone,
    "direction" character varying(3) NOT NULL,
    "amount" numeric(18,2) NOT NULL,
    "currency" character varying(3),
    "balance" numeric(18,2),
    "description" text,
    "counterparty_name" character varying(255),
    "counterparty_account" character varying(64),
    "raw" json,
    "matched_rule_id" bigint,
    "matched_meta_id" bigint,
    "matched_record_id" bigint,
    "matched_previous" text,
    "matched_at" timestamp(0) without time zone,
    "matched_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "chat_members" (
    "id" bigserial,
    "chat_id" bigint NOT NULL,
    "user_id" bigint NOT NULL,
    "last_read_message_id" bigint NOT NULL DEFAULT '0'::bigint,
    "typing_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "chat_messages" (
    "id" bigserial,
    "chat_id" bigint NOT NULL,
    "user_id" bigint,
    "kind" character varying(10) NOT NULL DEFAULT 'text'::character varying,
    "body" text NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "data" json
)
-- @@
CREATE TABLE "chats" (
    "id" bigserial,
    "type" character varying(10) NOT NULL,
    "name" character varying(255),
    "direct_key" character varying(41),
    "created_by" bigint,
    "last_message_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "config" (
    "id" bigserial,
    "code" character varying(191) NOT NULL,
    "description" character varying(255),
    "value_type" character varying(20) NOT NULL DEFAULT 'string'::character varying,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "config_user_value" (
    "id" bigserial,
    "config_id" bigint NOT NULL,
    "user_id" bigint,
    "value" text,
    "customer_id" bigint,
    "config_value_id" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "config_value" (
    "id" bigserial,
    "config_id" bigint NOT NULL,
    "value" character varying(255) NOT NULL,
    "description" character varying(255),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "content_map" (
    "id" bigserial,
    "content_id" bigint NOT NULL,
    "record_id" bigint NOT NULL,
    "workflow_meta_id" bigint NOT NULL,
    "param_id" bigint NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "contents" (
    "id" bigserial,
    "physical_path" character varying(500) NOT NULL,
    "file_name" character varying(255) NOT NULL,
    "file_extension" character varying(20),
    "file_size" bigint NOT NULL DEFAULT '0'::bigint,
    "description" text,
    "type_id" bigint,
    "is_public" boolean NOT NULL DEFAULT false,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "exchange_rates" (
    "id" bigserial,
    "rate_date" date NOT NULL,
    "currency" character varying(8) NOT NULL,
    "rate" numeric(20,6) NOT NULL,
    "source" character varying(32) NOT NULL DEFAULT 'mongolbank'::character varying,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "int_golomt_bank" (
    "id" bigint NOT NULL,
    "name" character varying(255) NOT NULL,
    "is_active" boolean NOT NULL DEFAULT true,
    "environment" character varying(255) NOT NULL DEFAULT 'production'::character varying,
    "username" character varying(255) NOT NULL,
    "password" text NOT NULL,
    "register_no" character varying(255) NOT NULL,
    "session_key" text NOT NULL,
    "iv_key" text NOT NULL,
    "last_used_at" timestamp(0) without time zone,
    "last_error" text,
    "last_error_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "int_khan_bank" (
    "id" bigint NOT NULL,
    "name" character varying(255) NOT NULL,
    "is_active" boolean NOT NULL DEFAULT true,
    "environment" character varying(255) NOT NULL DEFAULT 'production'::character varying,
    "username" character varying(255) NOT NULL,
    "password" text NOT NULL,
    "last_used_at" timestamp(0) without time zone,
    "last_error" text,
    "last_error_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "int_tdb_bank" (
    "id" bigint NOT NULL,
    "name" character varying(255) NOT NULL,
    "is_active" boolean NOT NULL DEFAULT true,
    "environment" character varying(255) NOT NULL DEFAULT 'production'::character varying,
    "client_id" character varying(255) NOT NULL,
    "client_secret" text NOT NULL,
    "last_used_at" timestamp(0) without time zone,
    "last_error" text,
    "last_error_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "integrations" (
    "id" bigserial,
    "provider" character varying(32) NOT NULL,
    "service" character varying(255),
    "name" character varying(255) NOT NULL,
    "is_active" boolean NOT NULL DEFAULT true,
    "last_used_at" timestamp(0) without time zone,
    "last_error" text,
    "last_error_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "languages" (
    "id" bigserial,
    "code" character varying(10) NOT NULL,
    "name" character varying(100) NOT NULL,
    "is_source" boolean NOT NULL DEFAULT false,
    "is_default" boolean NOT NULL DEFAULT false,
    "is_active" boolean NOT NULL DEFAULT true,
    "order_number" integer NOT NULL DEFAULT 0,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_actions" (
    "id" bigserial,
    "grid_meta_id" bigint NOT NULL,
    "action" character varying(20) NOT NULL,
    "label" character varying(255) NOT NULL,
    "icon_cls" character varying(255),
    "form_meta_id" bigint,
    "get_meta_id" bigint,
    "needs_row" boolean NOT NULL DEFAULT false,
    "show_in_row" boolean NOT NULL DEFAULT false,
    "order_number" integer NOT NULL DEFAULT 1,
    "json_config" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "show_in_toolbar" boolean NOT NULL DEFAULT true
)
-- @@
CREATE TABLE "meta_apps" (
    "id" bigserial,
    "meta_id" bigint NOT NULL,
    "menu_side" character varying(16),
    "mobile" json,
    "show_icon" boolean,
    "show_cover" boolean,
    "show_background" boolean,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_calendars" (
    "id" bigserial,
    "meta_id" bigint NOT NULL,
    "default_view" character varying(8),
    "day_start" smallint,
    "day_end" smallint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_datagrids" (
    "id" bigserial,
    "meta_id" bigint NOT NULL,
    "sort" json,
    "group_by" json,
    "frozen_columns" smallint,
    "row_numbers" boolean,
    "row_height" character varying(16),
    "row_actions" boolean,
    "pagination" boolean,
    "page_size" integer,
    "page_sizes" json,
    "height" integer,
    "width" integer,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_forms" (
    "id" bigserial,
    "meta_id" bigint NOT NULL,
    "layout" character varying(16),
    "save_and_add" boolean,
    "process_main_at" json,
    "print_meta_id" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "remove_duplicates" boolean
)
-- @@
CREATE TABLE "meta_meta_map" (
    "id" bigserial,
    "src_meta_id" bigint NOT NULL,
    "trg_meta_id" bigint NOT NULL,
    "src_path" character varying(255),
    "trg_path" character varying(255),
    "src_param_id" bigint,
    "trg_param_id" bigint,
    "type" character varying(30) NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_notification_map" (
    "id" bigserial,
    "notification_id" bigint NOT NULL,
    "meta_id" bigint,
    "status_id" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_param_map" (
    "id" bigserial,
    "meta_map_id" bigint NOT NULL,
    "src_param_id" bigint NOT NULL,
    "trg_param_id" bigint NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_params" (
    "id" bigserial,
    "order_number" integer NOT NULL,
    "field_path" character varying(255) NOT NULL,
    "param_name" character varying(255) NOT NULL,
    "column_path" character varying(255),
    "label_name" character varying(255),
    "data_type" character varying(255) NOT NULL,
    "data_mask" character varying(255),
    "render_type" character varying(255),
    "icon_cls" character varying(255),
    "main_meta_id" bigint NOT NULL,
    "ref_meta_id" bigint,
    "is_primary" boolean NOT NULL DEFAULT false,
    "is_show" boolean NOT NULL DEFAULT true,
    "is_required" boolean NOT NULL DEFAULT false,
    "is_criteria" boolean NOT NULL DEFAULT false,
    "is_unique" boolean NOT NULL DEFAULT false,
    "is_merge" boolean NOT NULL DEFAULT false,
    "is_select" boolean NOT NULL DEFAULT false,
    "is_mandatory_criteria" boolean NOT NULL DEFAULT false,
    "default_value" character varying(255),
    "min_value" character varying(255),
    "max_value" character varying(255),
    "column_width" character varying(255),
    "expression_string" text,
    "json_config" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "parent_id" bigint,
    "display_field" character varying(255),
    "value_field" character varying(255),
    "is_label" boolean NOT NULL DEFAULT false,
    "is_parent" boolean NOT NULL DEFAULT false,
    "group_type" character varying(20),
    "position" character varying(20),
    "description" text,
    "config" character varying(191)
)
-- @@
CREATE TABLE "meta_permissions" (
    "id" bigserial,
    "meta_id" bigint NOT NULL,
    "role_id" bigint NOT NULL,
    "can_view" boolean NOT NULL DEFAULT true,
    "can_create" boolean NOT NULL DEFAULT false,
    "can_edit" boolean NOT NULL DEFAULT false,
    "can_delete" boolean NOT NULL DEFAULT false
)
-- @@
CREATE TABLE "meta_pivots" (
    "id" bigserial,
    "meta_id" bigint NOT NULL,
    "name" character varying(100) NOT NULL,
    "layout" json NOT NULL,
    "is_shared" boolean NOT NULL DEFAULT false,
    "is_default" boolean NOT NULL DEFAULT false,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "company_id" bigint
)
-- @@
CREATE TABLE "meta_process_behaviour" (
    "id" bigserial,
    "workflow_id" bigint NOT NULL,
    "source_path" character varying(255) NOT NULL,
    "target_path" character varying(255) NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_process_transition" (
    "id" bigserial,
    "main_process_id" bigint NOT NULL,
    "source_id" bigint,
    "target_id" bigint NOT NULL,
    "criteria" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_process_workflow" (
    "id" bigserial,
    "main_process_id" bigint NOT NULL,
    "process_id" bigint NOT NULL,
    "order_number" integer NOT NULL DEFAULT 0,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "pos_x" integer,
    "pos_y" integer,
    "on_status_id" bigint,
    "stop_message" character varying(500)
)
-- @@
CREATE TABLE "meta_query_map" (
    "meta_id" bigint NOT NULL,
    "query_id" bigint NOT NULL
)
-- @@
CREATE TABLE "meta_record_map" (
    "id" bigserial,
    "src_meta_id" bigint NOT NULL,
    "src_record_id" bigint NOT NULL,
    "trg_meta_id" bigint NOT NULL,
    "trg_record_id" bigint NOT NULL,
    "src_param_id" bigint,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_saved_views" (
    "id" bigserial,
    "meta_id" bigint NOT NULL,
    "name" character varying(100) NOT NULL,
    "config" json NOT NULL,
    "is_shared" boolean NOT NULL DEFAULT false,
    "company_id" bigint,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_schedules" (
    "id" bigserial,
    "schedule_id" bigint NOT NULL,
    "process_id" bigint NOT NULL,
    "view_id" bigint NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_script_map" (
    "meta_id" bigint NOT NULL,
    "event" character varying(20) NOT NULL,
    "script_id" bigint NOT NULL
)
-- @@
CREATE TABLE "meta_shares" (
    "id" bigserial,
    "meta_id" bigint NOT NULL,
    "user_id" bigint NOT NULL,
    "shared_by" bigint,
    "created_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_stars" (
    "user_id" bigint NOT NULL,
    "meta_id" bigint NOT NULL,
    "created_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_structures" (
    "id" bigserial,
    "meta_id" bigint NOT NULL,
    "table_name" character varying(255) NOT NULL,
    "columns" json NOT NULL,
    "applied_at" timestamp(0) without time zone,
    "applied_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "is_shared" boolean NOT NULL DEFAULT false
)
-- @@
CREATE TABLE "meta_styles" (
    "id" bigserial,
    "meta_id" bigint NOT NULL,
    "param_id" bigint,
    "order_number" integer NOT NULL DEFAULT 1,
    "criteria" text,
    "text_style" character varying(32),
    "text_color" character varying(16),
    "background_color" character varying(16),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_tag_map" (
    "id" bigserial,
    "meta_id" bigint NOT NULL,
    "tag_id" bigint NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "meta_types" (
    "id" bigserial,
    "code" character varying(255) NOT NULL,
    "name" character varying(255) NOT NULL,
    "is_active" boolean NOT NULL DEFAULT true,
    "description" text,
    "parent_id" bigint
)
-- @@
CREATE TABLE "meta_versions" (
    "id" bigserial,
    "meta_id" bigint NOT NULL,
    "version_no" integer NOT NULL,
    "code" character varying(255) NOT NULL,
    "name" character varying(255) NOT NULL,
    "note" character varying(255),
    "snapshot" text NOT NULL,
    "hash" character varying(64) NOT NULL,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "is_auto" boolean NOT NULL DEFAULT false
)
-- @@
CREATE TABLE "meta_views" (
    "user_id" bigint NOT NULL,
    "meta_id" bigint NOT NULL,
    "viewed_at" timestamp(0) without time zone NOT NULL,
    "open_count" integer NOT NULL DEFAULT 0
)
-- @@
CREATE TABLE "metas" (
    "id" bigserial,
    "code" character varying(255) NOT NULL,
    "name" character varying(255) NOT NULL,
    "label_name" character varying(255),
    "is_active" boolean NOT NULL DEFAULT true,
    "created_by" bigint,
    "updated_by" bigint,
    "ref_meta_id" bigint,
    "description" text,
    "table_name" character varying(191),
    "json_config" json,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "type_id" bigint,
    "widget_id" bigint,
    "is_open" boolean NOT NULL DEFAULT false,
    "is_log" boolean NOT NULL DEFAULT false,
    "is_public" boolean NOT NULL DEFAULT false,
    "image_path" character varying(255),
    "cover_path" character varying(255),
    "background_path" character varying(255),
    "path" character varying(255),
    "style" character varying(30),
    "sub_meta_type_id" bigint,
    "filter_layout" character varying(16)
)
-- @@
CREATE TABLE "patch_installs" (
    "id" bigserial,
    "patch_code" character varying(100),
    "patch_name" character varying(255) NOT NULL,
    "description" text,
    "hash" character varying(64) NOT NULL,
    "source" character varying(255),
    "released_at" timestamp(0) without time zone,
    "existing" character varying(10) NOT NULL,
    "result" json NOT NULL,
    "package" text NOT NULL,
    "installed_by" bigint,
    "installed_at" timestamp(0) without time zone,
    "rolled_back_at" timestamp(0) without time zone,
    "rolled_back_by" bigint
)
-- @@
CREATE TABLE "patch_metas" (
    "id" bigserial,
    "patch_id" bigint NOT NULL,
    "meta_id" bigint NOT NULL
)
-- @@
CREATE TABLE "patches" (
    "id" bigserial,
    "code" character varying(100) NOT NULL,
    "name" character varying(255) NOT NULL,
    "description" text,
    "with_used" boolean NOT NULL DEFAULT false,
    "status" character varying(10) NOT NULL DEFAULT 'draft'::character varying,
    "package" text,
    "hash" character varying(64),
    "released_at" timestamp(0) without time zone,
    "released_by" bigint,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "data_tables" json
)
-- @@
CREATE TABLE "queries" (
    "id" bigserial,
    "code" character varying(255) NOT NULL,
    "body" text NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "record_log" (
    "id" bigserial,
    "meta_id" bigint,
    "table_name" character varying(64) NOT NULL,
    "record_id" bigint NOT NULL,
    "action" character varying(10) NOT NULL,
    "changes" json,
    "snapshot" json,
    "user_id" bigint,
    "source" character varying(20) NOT NULL DEFAULT 'form'::character varying,
    "batch_id" uuid,
    "created_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "role_log" (
    "id" bigserial,
    "role_id" bigint NOT NULL,
    "action" character varying(10) NOT NULL,
    "changes" json NOT NULL,
    "user_id" bigint,
    "created_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "roles" (
    "id" bigserial,
    "code" character varying(255) NOT NULL,
    "name" character varying(255) NOT NULL,
    "description" text,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "features" json
)
-- @@
CREATE TABLE "schedules" (
    "id" bigserial,
    "code" character varying(255) NOT NULL,
    "name" character varying(255) NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "scripts" (
    "id" bigserial,
    "code" character varying(255) NOT NULL,
    "body" text NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "session_values" (
    "id" bigserial,
    "path" character varying(100) NOT NULL,
    "query" text NOT NULL,
    "param" character varying(100),
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "site_domains" (
    "id" bigserial,
    "site_meta_id" bigint NOT NULL,
    "host" character varying(190) NOT NULL,
    "is_primary" boolean NOT NULL DEFAULT false,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "site_releases" (
    "id" bigserial,
    "site_meta_id" bigint NOT NULL,
    "param_id" bigint,
    "page_meta_id" bigint,
    "path" character varying(255),
    "snapshot" json,
    "hash" character varying(40),
    "checks" json,
    "note" text,
    "restored_from_id" bigint,
    "publish_at" timestamp(0) without time zone NOT NULL,
    "published_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "site_visits" (
    "id" bigserial,
    "site_meta_id" bigint NOT NULL,
    "path" character varying(255) NOT NULL,
    "day" date NOT NULL,
    "views" integer NOT NULL DEFAULT 0
)
-- @@
CREATE TABLE "tags" (
    "id" bigserial,
    "name" character varying(50) NOT NULL,
    "color" character varying(20),
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "translations" (
    "id" bigserial,
    "meta_id" bigint NOT NULL,
    "table_name" character varying(64) NOT NULL,
    "row_id" bigint NOT NULL,
    "field" character varying(64) NOT NULL,
    "locale" character varying(10) NOT NULL,
    "value" text NOT NULL,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "user_notifications" (
    "id" bigserial,
    "user_id" bigint NOT NULL,
    "type" character varying(20) NOT NULL DEFAULT 'info'::character varying,
    "title" character varying(255) NOT NULL,
    "body" text,
    "link" character varying(255),
    "read_at" timestamp(0) without time zone,
    "created_at" timestamp(0) without time zone,
    "notification_meta_id" bigint,
    "email_status" character varying(10),
    "email_error" character varying(255),
    "emailed_at" timestamp(0) without time zone
)
-- @@
CREATE TABLE "user_roles" (
    "user_id" bigint NOT NULL,
    "role_id" bigint NOT NULL
)
-- @@
CREATE TABLE "wfm_status" (
    "id" bigserial,
    "code" character varying(255) NOT NULL,
    "name" character varying(255) NOT NULL,
    "workflow_meta_id" bigint,
    "color" character varying(255),
    "meta_id" bigint,
    "label_name" character varying(255),
    "is_locked" boolean NOT NULL DEFAULT false
)
-- @@
CREATE TABLE "wfm_status_log" (
    "id" bigserial,
    "workflow_meta_id" bigint NOT NULL,
    "record_id" bigint NOT NULL,
    "status_id" bigint NOT NULL,
    "created_by" bigint,
    "created_at" timestamp(0) without time zone,
    "prev_status_id" bigint,
    "time_spent" bigint
)
-- @@
CREATE TABLE "wfm_status_permissions" (
    "id" bigserial,
    "status_id" bigint NOT NULL,
    "role_id" bigint NOT NULL,
    "can_enter" boolean NOT NULL DEFAULT false,
    "can_see" boolean NOT NULL DEFAULT false
)
-- @@
CREATE TABLE "wfm_transition" (
    "id" bigserial,
    "prev_status_id" bigint,
    "next_status_id" bigint NOT NULL,
    "criteria" text,
    "prev_id" bigint,
    "next_id" bigint,
    "source_id" bigint,
    "is_transition" boolean NOT NULL DEFAULT true,
    "workflow_meta_id" bigint NOT NULL
)
-- @@
CREATE TABLE "wfm_transition_roles" (
    "id" bigserial,
    "transition_id" bigint NOT NULL,
    "role_id" bigint NOT NULL
)
-- @@
CREATE TABLE "widgets" (
    "id" bigserial,
    "code" character varying(255) NOT NULL,
    "name" character varying(255) NOT NULL,
    "category" character varying(255) NOT NULL DEFAULT 'Content'::character varying,
    "renderer" character varying(50) NOT NULL,
    "icon" character varying(255),
    "description" text,
    "is_active" boolean NOT NULL DEFAULT true,
    "order_number" integer NOT NULL DEFAULT 0,
    "created_at" timestamp(0) without time zone,
    "updated_at" timestamp(0) without time zone,
    "template_meta_id" bigint
)
-- @@
ALTER TABLE "autonumbers" ADD CONSTRAINT "autonumbers_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "autonumbers" ADD CONSTRAINT "autonumbers_table_name_column_name_prefix_suffix_unique" UNIQUE (table_name, column_name, prefix, suffix)
-- @@
ALTER TABLE "bank_accounts" ADD CONSTRAINT "bank_accounts_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "bank_accounts" ADD CONSTRAINT "bank_accounts_integration_id_account_number_unique" UNIQUE (integration_id, account_number)
-- @@
ALTER TABLE "bank_match_rules" ADD CONSTRAINT "bank_match_rules_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "bank_transactions" ADD CONSTRAINT "bank_transactions_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "bank_transactions" ADD CONSTRAINT "bank_transactions_bank_account_id_bank_ref_unique" UNIQUE (bank_account_id, bank_ref)
-- @@
ALTER TABLE "chat_members" ADD CONSTRAINT "chat_members_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "chat_members" ADD CONSTRAINT "chat_members_chat_id_user_id_unique" UNIQUE (chat_id, user_id)
-- @@
ALTER TABLE "chat_messages" ADD CONSTRAINT "chat_messages_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "chats" ADD CONSTRAINT "chats_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "chats" ADD CONSTRAINT "chats_direct_key_unique" UNIQUE (direct_key)
-- @@
ALTER TABLE "config" ADD CONSTRAINT "config_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "config" ADD CONSTRAINT "config_code_unique" UNIQUE (code)
-- @@
ALTER TABLE "config_user_value" ADD CONSTRAINT "config_user_value_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "config_value" ADD CONSTRAINT "config_value_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "content_map" ADD CONSTRAINT "content_map_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "content_map" ADD CONSTRAINT "content_map_content_id_record_id_param_id_unique" UNIQUE (content_id, record_id, param_id)
-- @@
ALTER TABLE "contents" ADD CONSTRAINT "contents_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "exchange_rates" ADD CONSTRAINT "exchange_rates_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "exchange_rates" ADD CONSTRAINT "exchange_rates_rate_date_currency_source_unique" UNIQUE (rate_date, currency, source)
-- @@
ALTER TABLE "int_golomt_bank" ADD CONSTRAINT "int_golomt_bank_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "int_khan_bank" ADD CONSTRAINT "int_khan_bank_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "int_tdb_bank" ADD CONSTRAINT "int_tdb_bank_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "integrations" ADD CONSTRAINT "integrations_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "languages" ADD CONSTRAINT "languages_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "languages" ADD CONSTRAINT "languages_code_unique" UNIQUE (code)
-- @@
ALTER TABLE "meta_actions" ADD CONSTRAINT "meta_actions_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_apps" ADD CONSTRAINT "meta_apps_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_apps" ADD CONSTRAINT "meta_apps_meta_id_unique" UNIQUE (meta_id)
-- @@
ALTER TABLE "meta_calendars" ADD CONSTRAINT "meta_calendars_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_calendars" ADD CONSTRAINT "meta_calendars_meta_id_unique" UNIQUE (meta_id)
-- @@
ALTER TABLE "meta_datagrids" ADD CONSTRAINT "meta_datagrids_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_datagrids" ADD CONSTRAINT "meta_datagrids_meta_id_unique" UNIQUE (meta_id)
-- @@
ALTER TABLE "meta_forms" ADD CONSTRAINT "meta_forms_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_forms" ADD CONSTRAINT "meta_forms_meta_id_unique" UNIQUE (meta_id)
-- @@
ALTER TABLE "meta_meta_map" ADD CONSTRAINT "meta_meta_map_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_notification_map" ADD CONSTRAINT "meta_notification_map_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_notification_map" ADD CONSTRAINT "meta_notification_map_notification_id_unique" UNIQUE (notification_id)
-- @@
ALTER TABLE "meta_param_map" ADD CONSTRAINT "meta_param_map_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_param_map" ADD CONSTRAINT "meta_param_map_meta_map_id_trg_param_id_unique" UNIQUE (meta_map_id, trg_param_id)
-- @@
ALTER TABLE "meta_params" ADD CONSTRAINT "meta_params_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_permissions" ADD CONSTRAINT "meta_permissions_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_permissions" ADD CONSTRAINT "meta_permissions_meta_id_role_id_unique" UNIQUE (meta_id, role_id)
-- @@
ALTER TABLE "meta_pivots" ADD CONSTRAINT "meta_pivots_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_process_behaviour" ADD CONSTRAINT "meta_process_behaviour_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_process_transition" ADD CONSTRAINT "meta_process_transition_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_process_workflow" ADD CONSTRAINT "meta_process_workflow_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_query_map" ADD CONSTRAINT "meta_query_map_pkey" PRIMARY KEY (meta_id)
-- @@
ALTER TABLE "meta_record_map" ADD CONSTRAINT "meta_record_map_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_record_map" ADD CONSTRAINT "meta_record_map_src_param_id_src_record_id_trg_record_id_unique" UNIQUE (src_param_id, src_record_id, trg_record_id)
-- @@
ALTER TABLE "meta_saved_views" ADD CONSTRAINT "meta_saved_views_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_schedules" ADD CONSTRAINT "meta_schedules_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_script_map" ADD CONSTRAINT "meta_script_map_pkey" PRIMARY KEY (meta_id, event)
-- @@
ALTER TABLE "meta_shares" ADD CONSTRAINT "meta_shares_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_shares" ADD CONSTRAINT "meta_shares_meta_id_user_id_unique" UNIQUE (meta_id, user_id)
-- @@
ALTER TABLE "meta_stars" ADD CONSTRAINT "meta_stars_pkey" PRIMARY KEY (user_id, meta_id)
-- @@
ALTER TABLE "meta_structures" ADD CONSTRAINT "meta_structures_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_structures" ADD CONSTRAINT "meta_structures_meta_id_unique" UNIQUE (meta_id)
-- @@
ALTER TABLE "meta_structures" ADD CONSTRAINT "meta_structures_table_name_unique" UNIQUE (table_name)
-- @@
ALTER TABLE "meta_styles" ADD CONSTRAINT "meta_styles_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_tag_map" ADD CONSTRAINT "meta_tag_map_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_tag_map" ADD CONSTRAINT "meta_tag_map_meta_id_tag_id_unique" UNIQUE (meta_id, tag_id)
-- @@
ALTER TABLE "meta_types" ADD CONSTRAINT "meta_types_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_types" ADD CONSTRAINT "meta_types_code_unique" UNIQUE (code)
-- @@
ALTER TABLE "meta_versions" ADD CONSTRAINT "meta_versions_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "meta_versions" ADD CONSTRAINT "meta_versions_meta_id_version_no_unique" UNIQUE (meta_id, version_no)
-- @@
ALTER TABLE "meta_views" ADD CONSTRAINT "meta_views_pkey" PRIMARY KEY (user_id, meta_id)
-- @@
ALTER TABLE "metas" ADD CONSTRAINT "metas_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "metas" ADD CONSTRAINT "metas_code_unique" UNIQUE (code)
-- @@
ALTER TABLE "patch_installs" ADD CONSTRAINT "patch_installs_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "patch_metas" ADD CONSTRAINT "patch_metas_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "patch_metas" ADD CONSTRAINT "patch_metas_patch_id_meta_id_unique" UNIQUE (patch_id, meta_id)
-- @@
ALTER TABLE "patches" ADD CONSTRAINT "patches_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "patches" ADD CONSTRAINT "patches_code_unique" UNIQUE (code)
-- @@
ALTER TABLE "queries" ADD CONSTRAINT "queries_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "queries" ADD CONSTRAINT "queries_code_unique" UNIQUE (code)
-- @@
ALTER TABLE "record_log" ADD CONSTRAINT "record_log_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "role_log" ADD CONSTRAINT "role_log_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "roles" ADD CONSTRAINT "roles_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "roles" ADD CONSTRAINT "roles_code_unique" UNIQUE (code)
-- @@
ALTER TABLE "schedules" ADD CONSTRAINT "schedules_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "schedules" ADD CONSTRAINT "schedules_code_unique" UNIQUE (code)
-- @@
ALTER TABLE "scripts" ADD CONSTRAINT "scripts_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "scripts" ADD CONSTRAINT "scripts_code_unique" UNIQUE (code)
-- @@
ALTER TABLE "session_values" ADD CONSTRAINT "session_values_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "session_values" ADD CONSTRAINT "session_values_path_unique" UNIQUE (path)
-- @@
ALTER TABLE "site_domains" ADD CONSTRAINT "site_domains_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "site_domains" ADD CONSTRAINT "site_domains_host_unique" UNIQUE (host)
-- @@
ALTER TABLE "site_releases" ADD CONSTRAINT "site_releases_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "site_visits" ADD CONSTRAINT "site_visits_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "site_visits" ADD CONSTRAINT "site_visits_site_meta_id_path_day_unique" UNIQUE (site_meta_id, path, day)
-- @@
ALTER TABLE "tags" ADD CONSTRAINT "tags_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "tags" ADD CONSTRAINT "tags_name_unique" UNIQUE (name)
-- @@
ALTER TABLE "translations" ADD CONSTRAINT "translations_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "translations" ADD CONSTRAINT "translations_table_name_row_id_field_locale_unique" UNIQUE (table_name, row_id, field, locale)
-- @@
ALTER TABLE "user_notifications" ADD CONSTRAINT "user_notifications_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "user_roles" ADD CONSTRAINT "user_roles_pkey" PRIMARY KEY (user_id, role_id)
-- @@
ALTER TABLE "wfm_status" ADD CONSTRAINT "wfm_status_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "wfm_status" ADD CONSTRAINT "wfm_status_workflow_meta_id_code_unique" UNIQUE (workflow_meta_id, code)
-- @@
ALTER TABLE "wfm_status_log" ADD CONSTRAINT "wfm_status_log_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "wfm_status_permissions" ADD CONSTRAINT "wfm_status_permissions_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "wfm_status_permissions" ADD CONSTRAINT "wfm_status_permissions_status_id_role_id_unique" UNIQUE (status_id, role_id)
-- @@
ALTER TABLE "wfm_transition" ADD CONSTRAINT "wfm_transition_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "wfm_transition_roles" ADD CONSTRAINT "wfm_transition_roles_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "wfm_transition_roles" ADD CONSTRAINT "wfm_transition_roles_transition_id_role_id_unique" UNIQUE (transition_id, role_id)
-- @@
ALTER TABLE "widgets" ADD CONSTRAINT "widgets_pkey" PRIMARY KEY (id)
-- @@
ALTER TABLE "widgets" ADD CONSTRAINT "widgets_code_unique" UNIQUE (code)
-- @@
CREATE INDEX bank_accounts_integration_id_index ON bank_accounts USING btree (integration_id)
-- @@
CREATE INDEX bank_transactions_matched_meta_id_matched_record_id_index ON bank_transactions USING btree (matched_meta_id, matched_record_id)
-- @@
CREATE INDEX bank_transactions_bank_account_id_index ON bank_transactions USING btree (bank_account_id)
-- @@
CREATE INDEX bank_transactions_posted_at_index ON bank_transactions USING btree (posted_at)
-- @@
CREATE INDEX chat_members_user_id_index ON chat_members USING btree (user_id)
-- @@
CREATE INDEX chat_messages_chat_id_id_index ON chat_messages USING btree (chat_id, id)
-- @@
CREATE INDEX chats_last_message_at_index ON chats USING btree (last_message_at)
-- @@
CREATE INDEX config_user_value_customer_id_index ON config_user_value USING btree (customer_id)
-- @@
CREATE INDEX config_user_value_user_id_index ON config_user_value USING btree (user_id)
-- @@
CREATE INDEX content_map_param_id_record_id_index ON content_map USING btree (param_id, record_id)
-- @@
CREATE INDEX content_map_workflow_meta_id_record_id_index ON content_map USING btree (workflow_meta_id, record_id)
-- @@
CREATE INDEX contents_type_id_index ON contents USING btree (type_id)
-- @@
CREATE INDEX exchange_rates_currency_rate_date_index ON exchange_rates USING btree (currency, rate_date)
-- @@
CREATE INDEX integrations_provider_index ON integrations USING btree (provider)
-- @@
CREATE INDEX meta_actions_grid_meta_id_order_number_index ON meta_actions USING btree (grid_meta_id, order_number)
-- @@
CREATE INDEX meta_meta_map_src_meta_id_src_param_id_type_index ON meta_meta_map USING btree (src_meta_id, src_param_id, type)
-- @@
CREATE INDEX meta_params_main_meta_id_parent_id_order_number_index ON meta_params USING btree (main_meta_id, parent_id, order_number)
-- @@
CREATE INDEX meta_record_map_src_meta_id_src_record_id_index ON meta_record_map USING btree (src_meta_id, src_record_id)
-- @@
CREATE INDEX meta_record_map_trg_meta_id_trg_record_id_index ON meta_record_map USING btree (trg_meta_id, trg_record_id)
-- @@
CREATE INDEX meta_shares_user_id_index ON meta_shares USING btree (user_id)
-- @@
CREATE INDEX meta_styles_meta_id_order_number_index ON meta_styles USING btree (meta_id, order_number)
-- @@
CREATE INDEX meta_versions_meta_id_hash_index ON meta_versions USING btree (meta_id, hash)
-- @@
CREATE INDEX meta_versions_meta_id_index ON meta_versions USING btree (meta_id)
-- @@
CREATE INDEX meta_views_user_id_viewed_at_index ON meta_views USING btree (user_id, viewed_at)
-- @@
CREATE INDEX metas_table_name_index ON metas USING btree (table_name)
-- @@
CREATE INDEX patch_installs_hash_index ON patch_installs USING btree (hash)
-- @@
CREATE INDEX record_log_batch_id_index ON record_log USING btree (batch_id)
-- @@
CREATE INDEX record_log_meta_id_created_at_index ON record_log USING btree (meta_id, created_at)
-- @@
CREATE INDEX record_log_table_name_record_id_id_index ON record_log USING btree (table_name, record_id, id)
-- @@
CREATE INDEX role_log_role_id_id_index ON role_log USING btree (role_id, id)
-- @@
CREATE INDEX site_releases_param_id_publish_at_index ON site_releases USING btree (param_id, publish_at)
-- @@
CREATE INDEX site_releases_publish_at_index ON site_releases USING btree (publish_at)
-- @@
CREATE INDEX site_visits_site_meta_id_day_index ON site_visits USING btree (site_meta_id, day)
-- @@
CREATE INDEX translations_meta_id_locale_index ON translations USING btree (meta_id, locale)
-- @@
CREATE INDEX user_notifications_user_id_read_at_index ON user_notifications USING btree (user_id, read_at)
-- @@
CREATE INDEX wfm_status_log_workflow_meta_id_record_id_index ON wfm_status_log USING btree (workflow_meta_id, record_id)
-- @@
ALTER TABLE "bank_accounts" ADD CONSTRAINT "bank_accounts_integration_id_foreign" FOREIGN KEY (integration_id) REFERENCES integrations(id) ON DELETE SET NULL
-- @@
ALTER TABLE "bank_transactions" ADD CONSTRAINT "bank_transactions_bank_account_id_foreign" FOREIGN KEY (bank_account_id) REFERENCES bank_accounts(id) ON DELETE CASCADE
-- @@
ALTER TABLE "chat_members" ADD CONSTRAINT "chat_members_chat_id_foreign" FOREIGN KEY (chat_id) REFERENCES chats(id) ON DELETE CASCADE
-- @@
ALTER TABLE "chat_messages" ADD CONSTRAINT "chat_messages_chat_id_foreign" FOREIGN KEY (chat_id) REFERENCES chats(id) ON DELETE CASCADE
-- @@
ALTER TABLE "config_user_value" ADD CONSTRAINT "config_user_value_config_id_foreign" FOREIGN KEY (config_id) REFERENCES config(id) ON DELETE CASCADE
-- @@
ALTER TABLE "config_user_value" ADD CONSTRAINT "config_user_value_config_value_id_foreign" FOREIGN KEY (config_value_id) REFERENCES config_value(id) ON DELETE SET NULL
-- @@
ALTER TABLE "config_value" ADD CONSTRAINT "config_value_config_id_foreign" FOREIGN KEY (config_id) REFERENCES config(id) ON DELETE CASCADE
-- @@
ALTER TABLE "content_map" ADD CONSTRAINT "content_map_content_id_foreign" FOREIGN KEY (content_id) REFERENCES contents(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_actions" ADD CONSTRAINT "meta_actions_form_meta_id_foreign" FOREIGN KEY (form_meta_id) REFERENCES metas(id) ON DELETE SET NULL
-- @@
ALTER TABLE "meta_actions" ADD CONSTRAINT "meta_actions_get_meta_id_foreign" FOREIGN KEY (get_meta_id) REFERENCES metas(id) ON DELETE SET NULL
-- @@
ALTER TABLE "meta_actions" ADD CONSTRAINT "meta_actions_grid_meta_id_foreign" FOREIGN KEY (grid_meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_apps" ADD CONSTRAINT "meta_apps_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_calendars" ADD CONSTRAINT "meta_calendars_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_datagrids" ADD CONSTRAINT "meta_datagrids_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_forms" ADD CONSTRAINT "meta_forms_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_forms" ADD CONSTRAINT "meta_forms_print_meta_id_foreign" FOREIGN KEY (print_meta_id) REFERENCES metas(id) ON DELETE SET NULL
-- @@
ALTER TABLE "meta_meta_map" ADD CONSTRAINT "meta_meta_map_src_meta_id_foreign" FOREIGN KEY (src_meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_meta_map" ADD CONSTRAINT "meta_meta_map_src_param_id_foreign" FOREIGN KEY (src_param_id) REFERENCES meta_params(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_meta_map" ADD CONSTRAINT "meta_meta_map_trg_meta_id_foreign" FOREIGN KEY (trg_meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_meta_map" ADD CONSTRAINT "meta_meta_map_trg_param_id_foreign" FOREIGN KEY (trg_param_id) REFERENCES meta_params(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_notification_map" ADD CONSTRAINT "meta_notification_map_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE SET NULL
-- @@
ALTER TABLE "meta_notification_map" ADD CONSTRAINT "meta_notification_map_notification_id_foreign" FOREIGN KEY (notification_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_notification_map" ADD CONSTRAINT "meta_notification_map_status_id_foreign" FOREIGN KEY (status_id) REFERENCES wfm_status(id) ON DELETE SET NULL
-- @@
ALTER TABLE "meta_param_map" ADD CONSTRAINT "meta_param_map_meta_map_id_foreign" FOREIGN KEY (meta_map_id) REFERENCES meta_meta_map(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_param_map" ADD CONSTRAINT "meta_param_map_src_param_id_foreign" FOREIGN KEY (src_param_id) REFERENCES meta_params(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_param_map" ADD CONSTRAINT "meta_param_map_trg_param_id_foreign" FOREIGN KEY (trg_param_id) REFERENCES meta_params(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_params" ADD CONSTRAINT "meta_params_main_meta_id_foreign" FOREIGN KEY (main_meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_params" ADD CONSTRAINT "meta_params_parent_id_foreign" FOREIGN KEY (parent_id) REFERENCES meta_params(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_params" ADD CONSTRAINT "meta_params_ref_meta_id_foreign" FOREIGN KEY (ref_meta_id) REFERENCES metas(id) ON DELETE SET NULL
-- @@
ALTER TABLE "meta_permissions" ADD CONSTRAINT "meta_permissions_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_permissions" ADD CONSTRAINT "meta_permissions_role_id_foreign" FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_pivots" ADD CONSTRAINT "meta_pivots_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_process_behaviour" ADD CONSTRAINT "meta_process_behaviour_workflow_id_foreign" FOREIGN KEY (workflow_id) REFERENCES meta_process_workflow(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_process_transition" ADD CONSTRAINT "meta_process_transition_main_process_id_foreign" FOREIGN KEY (main_process_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_process_transition" ADD CONSTRAINT "meta_process_transition_source_id_foreign" FOREIGN KEY (source_id) REFERENCES meta_process_workflow(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_process_transition" ADD CONSTRAINT "meta_process_transition_target_id_foreign" FOREIGN KEY (target_id) REFERENCES meta_process_workflow(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_process_workflow" ADD CONSTRAINT "meta_process_workflow_main_process_id_foreign" FOREIGN KEY (main_process_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_process_workflow" ADD CONSTRAINT "meta_process_workflow_on_status_id_foreign" FOREIGN KEY (on_status_id) REFERENCES wfm_status(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_process_workflow" ADD CONSTRAINT "meta_process_workflow_process_id_foreign" FOREIGN KEY (process_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_query_map" ADD CONSTRAINT "meta_query_map_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_query_map" ADD CONSTRAINT "meta_query_map_query_id_foreign" FOREIGN KEY (query_id) REFERENCES queries(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_record_map" ADD CONSTRAINT "meta_record_map_src_meta_id_foreign" FOREIGN KEY (src_meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_record_map" ADD CONSTRAINT "meta_record_map_trg_meta_id_foreign" FOREIGN KEY (trg_meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_saved_views" ADD CONSTRAINT "meta_saved_views_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_schedules" ADD CONSTRAINT "meta_schedules_process_id_foreign" FOREIGN KEY (process_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_schedules" ADD CONSTRAINT "meta_schedules_schedule_id_foreign" FOREIGN KEY (schedule_id) REFERENCES schedules(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_schedules" ADD CONSTRAINT "meta_schedules_view_id_foreign" FOREIGN KEY (view_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_script_map" ADD CONSTRAINT "meta_script_map_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_script_map" ADD CONSTRAINT "meta_script_map_script_id_foreign" FOREIGN KEY (script_id) REFERENCES scripts(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_shares" ADD CONSTRAINT "meta_shares_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_stars" ADD CONSTRAINT "meta_stars_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_structures" ADD CONSTRAINT "meta_structures_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_styles" ADD CONSTRAINT "meta_styles_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_styles" ADD CONSTRAINT "meta_styles_param_id_foreign" FOREIGN KEY (param_id) REFERENCES meta_params(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_tag_map" ADD CONSTRAINT "meta_tag_map_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_tag_map" ADD CONSTRAINT "meta_tag_map_tag_id_foreign" FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_types" ADD CONSTRAINT "meta_types_parent_id_foreign" FOREIGN KEY (parent_id) REFERENCES meta_types(id) ON DELETE CASCADE
-- @@
ALTER TABLE "meta_views" ADD CONSTRAINT "meta_views_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "metas" ADD CONSTRAINT "metas_ref_meta_id_foreign" FOREIGN KEY (ref_meta_id) REFERENCES metas(id) ON DELETE SET NULL
-- @@
ALTER TABLE "metas" ADD CONSTRAINT "metas_sub_meta_type_id_foreign" FOREIGN KEY (sub_meta_type_id) REFERENCES meta_types(id) ON DELETE SET NULL
-- @@
ALTER TABLE "metas" ADD CONSTRAINT "metas_type_id_foreign" FOREIGN KEY (type_id) REFERENCES meta_types(id)
-- @@
ALTER TABLE "metas" ADD CONSTRAINT "metas_widget_id_foreign" FOREIGN KEY (widget_id) REFERENCES widgets(id) ON DELETE SET NULL
-- @@
ALTER TABLE "patch_metas" ADD CONSTRAINT "patch_metas_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "patch_metas" ADD CONSTRAINT "patch_metas_patch_id_foreign" FOREIGN KEY (patch_id) REFERENCES patches(id) ON DELETE CASCADE
-- @@
ALTER TABLE "record_log" ADD CONSTRAINT "record_log_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE SET NULL
-- @@
ALTER TABLE "role_log" ADD CONSTRAINT "role_log_role_id_foreign" FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
-- @@
ALTER TABLE "site_domains" ADD CONSTRAINT "site_domains_site_meta_id_foreign" FOREIGN KEY (site_meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "site_releases" ADD CONSTRAINT "site_releases_page_meta_id_foreign" FOREIGN KEY (page_meta_id) REFERENCES metas(id) ON DELETE SET NULL
-- @@
ALTER TABLE "site_releases" ADD CONSTRAINT "site_releases_param_id_foreign" FOREIGN KEY (param_id) REFERENCES meta_params(id) ON DELETE SET NULL
-- @@
ALTER TABLE "site_releases" ADD CONSTRAINT "site_releases_restored_from_id_foreign" FOREIGN KEY (restored_from_id) REFERENCES site_releases(id) ON DELETE SET NULL
-- @@
ALTER TABLE "site_releases" ADD CONSTRAINT "site_releases_site_meta_id_foreign" FOREIGN KEY (site_meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "site_visits" ADD CONSTRAINT "site_visits_site_meta_id_foreign" FOREIGN KEY (site_meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "translations" ADD CONSTRAINT "translations_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "user_notifications" ADD CONSTRAINT "user_notifications_notification_meta_id_foreign" FOREIGN KEY (notification_meta_id) REFERENCES metas(id) ON DELETE SET NULL
-- @@
ALTER TABLE "user_roles" ADD CONSTRAINT "user_roles_role_id_foreign" FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
-- @@
ALTER TABLE "wfm_status" ADD CONSTRAINT "wfm_status_meta_id_foreign" FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE SET NULL
-- @@
ALTER TABLE "wfm_status" ADD CONSTRAINT "wfm_status_workflow_meta_id_foreign" FOREIGN KEY (workflow_meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "wfm_status_log" ADD CONSTRAINT "wfm_status_log_prev_status_id_foreign" FOREIGN KEY (prev_status_id) REFERENCES wfm_status(id) ON DELETE RESTRICT
-- @@
ALTER TABLE "wfm_status_log" ADD CONSTRAINT "wfm_status_log_status_id_foreign" FOREIGN KEY (status_id) REFERENCES wfm_status(id) ON DELETE RESTRICT
-- @@
ALTER TABLE "wfm_status_log" ADD CONSTRAINT "wfm_status_log_workflow_meta_id_foreign" FOREIGN KEY (workflow_meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "wfm_status_permissions" ADD CONSTRAINT "wfm_status_permissions_role_id_foreign" FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
-- @@
ALTER TABLE "wfm_status_permissions" ADD CONSTRAINT "wfm_status_permissions_status_id_foreign" FOREIGN KEY (status_id) REFERENCES wfm_status(id) ON DELETE CASCADE
-- @@
ALTER TABLE "wfm_transition" ADD CONSTRAINT "wfm_transition_next_id_foreign" FOREIGN KEY (next_id) REFERENCES wfm_transition(id) ON DELETE SET NULL
-- @@
ALTER TABLE "wfm_transition" ADD CONSTRAINT "wfm_transition_next_status_id_foreign" FOREIGN KEY (next_status_id) REFERENCES wfm_status(id) ON DELETE CASCADE
-- @@
ALTER TABLE "wfm_transition" ADD CONSTRAINT "wfm_transition_prev_id_foreign" FOREIGN KEY (prev_id) REFERENCES wfm_transition(id) ON DELETE SET NULL
-- @@
ALTER TABLE "wfm_transition" ADD CONSTRAINT "wfm_transition_prev_status_id_foreign" FOREIGN KEY (prev_status_id) REFERENCES wfm_status(id) ON DELETE CASCADE
-- @@
ALTER TABLE "wfm_transition" ADD CONSTRAINT "wfm_transition_source_id_foreign" FOREIGN KEY (source_id) REFERENCES metas(id) ON DELETE SET NULL
-- @@
ALTER TABLE "wfm_transition" ADD CONSTRAINT "wfm_transition_workflow_meta_id_foreign" FOREIGN KEY (workflow_meta_id) REFERENCES metas(id) ON DELETE CASCADE
-- @@
ALTER TABLE "wfm_transition_roles" ADD CONSTRAINT "wfm_transition_roles_role_id_foreign" FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE
-- @@
ALTER TABLE "wfm_transition_roles" ADD CONSTRAINT "wfm_transition_roles_transition_id_foreign" FOREIGN KEY (transition_id) REFERENCES wfm_transition(id) ON DELETE CASCADE
-- @@
ALTER TABLE "widgets" ADD CONSTRAINT "widgets_template_meta_id_foreign" FOREIGN KEY (template_meta_id) REFERENCES metas(id) ON DELETE SET NULL
-- @@
CREATE OR REPLACE FUNCTION config_get(p_code character varying)
 RETURNS text
 LANGUAGE sql
 STABLE
AS $function$ SELECT COALESCE(cv.value, u.value)
FROM config c
JOIN config_user_value u ON u.config_id = c.id AND u.user_id IS NULL
LEFT JOIN config_value cv ON cv.id = u.config_value_id AND cv.config_id = c.id
WHERE c.code = p_code
ORDER BY  u.id
LIMIT 1 $function$
-- @@
CREATE OR REPLACE FUNCTION config_get_user(p_code character varying, p_user bigint)
 RETURNS text
 LANGUAGE sql
 STABLE
AS $function$ SELECT COALESCE(cv.value, u.value)
FROM config c
JOIN config_user_value u ON u.config_id = c.id AND (u.user_id = p_user OR u.user_id IS NULL)
LEFT JOIN config_value cv ON cv.id = u.config_value_id AND cv.config_id = c.id
WHERE c.code = p_code
ORDER BY u.user_id IS NULL, u.id
LIMIT 1 $function$
-- @@
CREATE OR REPLACE FUNCTION config_user_value_check()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
BEGIN
    IF NEW.config_value_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM config_value v WHERE v.id = NEW.config_value_id AND v.config_id = NEW.config_id) THEN
        RAISE EXCEPTION 'That value belongs to another setting.' USING ERRCODE = '45000';
    END IF;
    IF NEW.config_value_id IS NULL AND (SELECT c.value_type FROM config c WHERE c.id = NEW.config_id) = 'integer'
       AND NOT (TRIM(COALESCE(NEW.value, '')) ~ '^[0-9]+$') THEN
        RAISE EXCEPTION 'This setting takes a whole number.' USING ERRCODE = '45000';
    END IF;
    RETURN NEW;
END
$function$
-- @@
CREATE OR REPLACE FUNCTION integration_sync()
 RETURNS trigger
 LANGUAGE plpgsql
AS $function$
BEGIN
    IF TG_OP = 'INSERT' THEN
        IF NEW.id IS NULL THEN
            INSERT INTO integrations (provider, service, name, is_active, created_at, updated_at)
            VALUES (TG_ARGV[0], TG_ARGV[1], NEW.name, NEW.is_active, NEW.created_at, NEW.updated_at) RETURNING id INTO NEW.id;
        ELSIF NOT EXISTS (SELECT 1 FROM integrations WHERE id = NEW.id AND provider = TG_ARGV[0]) THEN
            RAISE EXCEPTION 'Connection % is not in the list of integrations', NEW.id;
        END IF;
        RETURN NEW;
    ELSIF TG_OP = 'UPDATE' THEN
        UPDATE integrations SET name = NEW.name, is_active = NEW.is_active, last_used_at = NEW.last_used_at,
            last_error = NEW.last_error, last_error_at = NEW.last_error_at, updated_at = NEW.updated_at WHERE id = NEW.id;
        RETURN NEW;
    END IF;
    DELETE FROM integrations WHERE id = OLD.id;
    RETURN OLD;
END;
$function$
-- @@
CREATE TRIGGER config_user_value_check BEFORE INSERT OR UPDATE ON config_user_value FOR EACH ROW EXECUTE FUNCTION config_user_value_check()
-- @@
CREATE TRIGGER int_golomt_bank_add BEFORE INSERT ON int_golomt_bank FOR EACH ROW EXECUTE FUNCTION integration_sync('golomt_bank', 'Golomt Bank')
-- @@
CREATE TRIGGER int_golomt_bank_sync AFTER DELETE OR UPDATE ON int_golomt_bank FOR EACH ROW EXECUTE FUNCTION integration_sync('golomt_bank')
-- @@
CREATE TRIGGER int_khan_bank_add BEFORE INSERT ON int_khan_bank FOR EACH ROW EXECUTE FUNCTION integration_sync('khan_bank', 'Khan Bank')
-- @@
CREATE TRIGGER int_khan_bank_sync AFTER DELETE OR UPDATE ON int_khan_bank FOR EACH ROW EXECUTE FUNCTION integration_sync('khan_bank')
-- @@
CREATE TRIGGER int_tdb_bank_add BEFORE INSERT ON int_tdb_bank FOR EACH ROW EXECUTE FUNCTION integration_sync('tdb_bank', 'TDB (Trade and Development Bank)')
-- @@
CREATE TRIGGER int_tdb_bank_sync AFTER DELETE OR UPDATE ON int_tdb_bank FOR EACH ROW EXECUTE FUNCTION integration_sync('tdb_bank')
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('4', 'app', 'App', true, 'An application with a menu that links to its screens.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('5', 'datagrid', 'Data grid', true, 'A table of records with columns, sorting and filters.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('6', 'form', 'Form', true, 'Fields for creating or editing one record.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('7', 'calendar', 'Calendar', true, 'Records shown as events on a calendar.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('8', 'gantt', 'Gantt chart', true, 'Records shown as bars on a timeline, like project tasks.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('9', 'map', 'Map', true, 'Records shown as pins on a map.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('10', 'tabs', 'Tabs', true, 'Several screens grouped under tabs.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('11', 'get', 'Get', true, 'A query that decides the values a form opens with.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('12', 'workflow', 'Workflow', true, 'Statuses and the moves between them, for the records of a table.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('13', 'dashboard', 'Dashboard', true, 'A layout of charts, each placed and sized on a grid.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('14', 'chart', 'Chart', true, 'Numbers from a table or query, drawn as a chart or a single figure.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('15', 'statement', 'Statement', true, 'Records grouped by columns, with subtotals and a grand total, to print or export.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('16', 'report', 'Report', true, 'A printable document for one record, such as a purchase order.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('17', 'excel_import', 'Excel import', true, 'Loads the rows of an Excel file into a table, each column mapped and checked by a row.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('18', 'page', 'Page', true, 'A page built from widgets: headings, text, images, buttons, charts and grids.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('19', 'widget', 'Widget', true, 'One widget from the library, with its settings, placed on pages.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('20', 'notification', 'Notification', true, 'A message sent to people when records are added, changed or move to a status.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('21', 'widget_template', 'Widget template', true, 'The parts of a composite widget, laid out like a page.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('22', 'widget_def', 'Widget settings', true, 'A library widget''s settings, one param each.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('23', 'workspace', 'Workspace', true, 'One record and everything about it, such as a tender with its items, bidders and evaluation.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('24', 'stage_query', 'Stage query', true, 'SQL that changes data (INSERT, UPDATE, DELETE) with named parameters, run by hand, after a form saves or on a schedule.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('25', 'query', 'Query', true, 'A SELECT drawn by dragging tables and views, joining them and picking columns, filters, groups and order; grids and other queries read it.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('26', 'theme', 'Theme', true, 'How the app looks: brand colour, greys, corners, font and size, in light and dark. Users pick one; one is the default, and an app can have its own.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('27', 'matrix', 'Matrix', true, 'A value for each pair of records from two grids, such as each bidder’s price for each item.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('1', 'website', 'Website', true, 'A public website: pages from the page builder with addresses, a menu, its own domains, publishing and visit counts.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('29', 'screen', 'Screen', true, 'A built-in screen of the system, such as market contracts, placed in an app’s menu like any other meta.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('2', 'structure', 'Structure', true, 'A database table: its params are the columns. Apply to database creates the table, then adds and changes columns.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('3', 'menu_style', 'Menu style', true, 'A look for an app’s side menu: background, edge, corners, gap, width and items. Made once, picked by any app.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('31', 'project', 'Project', true, 'A set of metas worked on together, in folders: its params map the metas to it. Opened in the project manager.', NULL)
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('34', 'chart_column', 'Columns', true, 'A chart drawn as Columns.', '14')
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('35', 'chart_bar', 'Bars', true, 'A chart drawn as Bars.', '14')
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('36', 'chart_line', 'Line', true, 'A chart drawn as Line.', '14')
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('37', 'chart_area', 'Area', true, 'A chart drawn as Area.', '14')
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('38', 'chart_pie', 'Pie', true, 'A chart drawn as Pie.', '14')
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('39', 'chart_donut', 'Donut', true, 'A chart drawn as Donut.', '14')
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('40', 'chart_kpi', 'Figure', true, 'A chart drawn as Figure.', '14')
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('41', 'chart_table', 'Table', true, 'A chart drawn as Table.', '14')
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('42', 'excel_import_insert', 'Add rows', true, NULL, '17')
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('43', 'excel_import_update', 'Update rows', true, NULL, '17')
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('44', 'excel_import_upsert', 'Add or update rows', true, NULL, '17')
-- @@
INSERT INTO "meta_types" ("id", "code", "name", "is_active", "description", "parent_id") VALUES ('45', 'model', 'Model', true, 'Data kept in one meta: its params make the table, and are the columns of its grid, the fields of its form and the headings of its Excel import.', NULL)
-- @@
SELECT setval(pg_get_serial_sequence('meta_types', 'id'), (SELECT MAX(id) FROM "meta_types"))
-- @@
INSERT INTO "migrations" ("migration", "batch") VALUES ('0001_01_01_000000_create_tables', 1)
-- @@
INSERT INTO "migrations" ("migration", "batch") VALUES ('0001_01_01_000001_insert_default_data', 1)
-- @@
INSERT INTO "migrations" ("migration", "batch") VALUES ('0001_01_01_000002_add_keys_indexes_and_triggers', 1)
-- @@
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_12_28_000000_move_queries_and_scripts_out_of_metas', 1)
-- @@
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_12_29_000000_create_bank_integration_tables', 1)
-- @@
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_12_29_094703_add_model_meta_type', 1)
-- @@
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_12_29_103113_add_description_to_meta_params', 1)
-- @@
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_12_29_105253_create_meta_record_map_table', 1)
-- @@
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_12_29_105903_let_buttons_connect_records', 1)
-- @@
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_12_29_111016_create_meta_pivots_table', 1)
-- @@
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_12_29_113047_let_people_keep_their_own_views', 1)
-- @@
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_12_29_125934_add_config_to_meta_params', 1)
-- @@
INSERT INTO "migrations" ("migration", "batch") VALUES ('2026_12_30_113007_let_moves_run_steps_and_lock_records', 1)
