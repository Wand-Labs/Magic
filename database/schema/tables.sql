-- Functions may read tables that are created further down.
SET LOCAL check_function_bodies = false;


CREATE OR REPLACE FUNCTION config_get(p_code character varying) RETURNS text
    LANGUAGE sql STABLE
    AS $$ SELECT COALESCE(cv.value, u.value)
FROM config c
JOIN config_user_value u ON u.config_id = c.id AND u.user_id IS NULL
LEFT JOIN config_value cv ON cv.id = u.config_value_id AND cv.config_id = c.id
WHERE c.code = p_code
ORDER BY  u.id
LIMIT 1 $$;

CREATE OR REPLACE FUNCTION config_get_user(p_code character varying, p_user bigint) RETURNS text
    LANGUAGE sql STABLE
    AS $$ SELECT COALESCE(cv.value, u.value)
FROM config c
JOIN config_user_value u ON u.config_id = c.id AND (u.user_id = p_user OR u.user_id IS NULL)
LEFT JOIN config_value cv ON cv.id = u.config_value_id AND cv.config_id = c.id
WHERE c.code = p_code
ORDER BY u.user_id IS NULL, u.id
LIMIT 1 $$;

CREATE OR REPLACE FUNCTION config_user_value_check() RETURNS trigger
    LANGUAGE plpgsql
    AS $_$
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
$_$;

CREATE TABLE api_webhooks (
    id bigint NOT NULL,
    customer_id bigint NOT NULL,
    token_id bigint NOT NULL,
    url character varying(2048) NOT NULL,
    secret text NOT NULL,
    events json NOT NULL,
    meta_ids json NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    failure_count integer DEFAULT 0 NOT NULL,
    last_delivered_at timestamp(0) without time zone,
    last_failed_at timestamp(0) without time zone,
    last_error character varying(500),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE api_webhooks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE api_webhooks_id_seq OWNED BY api_webhooks.id;

CREATE TABLE autonumbers (
    id bigint NOT NULL,
    table_name character varying(64) NOT NULL,
    column_name character varying(64) NOT NULL,
    prefix character varying(100) DEFAULT ''::character varying NOT NULL,
    suffix character varying(100) DEFAULT ''::character varying NOT NULL,
    last_value bigint DEFAULT '0'::bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE autonumbers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE autonumbers_id_seq OWNED BY autonumbers.id;

CREATE TABLE bank_accounts (
    id bigint NOT NULL,
    integration_id bigint,
    account_number character varying(64) NOT NULL,
    iban character varying(64),
    currency character varying(3),
    name character varying(255),
    is_active boolean DEFAULT true NOT NULL,
    read_until date,
    last_read_at timestamp(0) without time zone,
    last_error text,
    last_error_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    bank_name character varying(255),
    import_map json
);

CREATE SEQUENCE bank_accounts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE bank_accounts_id_seq OWNED BY bank_accounts.id;

CREATE TABLE bank_match_rules (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    meta_id bigint NOT NULL,
    reference_field character varying(64) NOT NULL,
    amount_field character varying(64) NOT NULL,
    set_field character varying(64) NOT NULL,
    set_value character varying(255) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE bank_match_rules_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE bank_match_rules_id_seq OWNED BY bank_match_rules.id;

CREATE TABLE bank_transactions (
    id bigint NOT NULL,
    bank_account_id bigint NOT NULL,
    bank_ref character varying(64) NOT NULL,
    posted_at timestamp(0) without time zone,
    direction character varying(3) NOT NULL,
    amount numeric(18,2) NOT NULL,
    currency character varying(3),
    balance numeric(18,2),
    description text,
    counterparty_name character varying(255),
    counterparty_account character varying(64),
    raw json,
    matched_rule_id bigint,
    matched_meta_id bigint,
    matched_record_id bigint,
    matched_previous text,
    matched_at timestamp(0) without time zone,
    matched_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE bank_transactions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE bank_transactions_id_seq OWNED BY bank_transactions.id;

CREATE TABLE cache (
    key character varying(255) NOT NULL,
    value text NOT NULL,
    expiration bigint NOT NULL
);

CREATE TABLE cache_locks (
    key character varying(255) NOT NULL,
    owner character varying(255) NOT NULL,
    expiration bigint NOT NULL
);

CREATE TABLE cal_events (
    id bigint NOT NULL,
    title character varying(255) NOT NULL,
    category character varying(255) DEFAULT 'meeting'::character varying NOT NULL,
    starts_at timestamp(0) without time zone NOT NULL,
    ends_at timestamp(0) without time zone,
    room_id bigint,
    organizer character varying(255),
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cal_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cal_events_id_seq OWNED BY cal_events.id;

CREATE TABLE cal_rooms (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    floor character varying(255),
    capacity integer DEFAULT 4 NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cal_rooms_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cal_rooms_id_seq OWNED BY cal_rooms.id;

CREATE TABLE chat_members (
    id bigint NOT NULL,
    chat_id bigint NOT NULL,
    user_id bigint NOT NULL,
    last_read_message_id bigint DEFAULT '0'::bigint NOT NULL,
    typing_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE chat_members_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE chat_members_id_seq OWNED BY chat_members.id;

CREATE TABLE chat_messages (
    id bigint NOT NULL,
    chat_id bigint NOT NULL,
    user_id bigint,
    kind character varying(10) DEFAULT 'text'::character varying NOT NULL,
    body text NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    data json
);

CREATE SEQUENCE chat_messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE chat_messages_id_seq OWNED BY chat_messages.id;

CREATE TABLE chat_posts (
    id bigint NOT NULL,
    integration_id bigint,
    chat character varying(255),
    text text NOT NULL,
    status character varying(16) DEFAULT 'queued'::character varying NOT NULL,
    attempts smallint DEFAULT '0'::smallint NOT NULL,
    provider character varying(48),
    provider_id character varying(255),
    error text,
    source character varying(64),
    record_table character varying(64),
    record_id bigint,
    sent_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE chat_posts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE chat_posts_id_seq OWNED BY chat_posts.id;

CREATE TABLE chats (
    id bigint NOT NULL,
    type character varying(10) NOT NULL,
    name character varying(255),
    direct_key character varying(41),
    created_by bigint,
    last_message_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    social_contact_id bigint
);

CREATE SEQUENCE chats_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE chats_id_seq OWNED BY chats.id;

CREATE TABLE climb_bookings (
    id bigint NOT NULL,
    session_id bigint NOT NULL,
    booking_date date NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255) NOT NULL,
    people smallint DEFAULT '1'::smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE climb_bookings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE climb_bookings_id_seq OWNED BY climb_bookings.id;

CREATE TABLE climb_busy_hours (
    id bigint NOT NULL,
    day_kind character varying(8) NOT NULL,
    hour character varying(2) NOT NULL,
    climbers smallint NOT NULL
);

CREATE SEQUENCE climb_busy_hours_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE climb_busy_hours_id_seq OWNED BY climb_busy_hours.id;

CREATE TABLE climb_sessions (
    id bigint NOT NULL,
    starts_at character varying(5) NOT NULL,
    ends_at character varying(5) NOT NULL,
    name character varying(255) NOT NULL,
    area character varying(255) NOT NULL,
    capacity smallint NOT NULL
);

CREATE SEQUENCE climb_sessions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE climb_sessions_id_seq OWNED BY climb_sessions.id;

CREATE TABLE cm_alerts (
    id bigint NOT NULL,
    kind character varying(30) NOT NULL,
    ref_key character varying(60) NOT NULL,
    contract_id bigint NOT NULL,
    owner_id bigint,
    title character varying(255) NOT NULL,
    due_on date,
    alerted_on date NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_alerts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_alerts_id_seq OWNED BY cm_alerts.id;

CREATE TABLE cm_collaterals (
    id bigint NOT NULL,
    collateral_no character varying(30) NOT NULL,
    contract_id bigint NOT NULL,
    party_id bigint,
    kind character varying(30) DEFAULT 'performance_bond'::character varying NOT NULL,
    issuer character varying(255),
    reference_no character varying(255),
    amount numeric(16,2) DEFAULT '0'::numeric NOT NULL,
    currency character varying(3) DEFAULT 'MNT'::character varying NOT NULL,
    issued_on date,
    expires_on date,
    status character varying(20) DEFAULT 'active'::character varying NOT NULL,
    released_on date,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_collaterals_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_collaterals_id_seq OWNED BY cm_collaterals.id;

CREATE TABLE cm_completion_act_lines (
    id bigint NOT NULL,
    act_id bigint NOT NULL,
    contract_line_id bigint,
    item_id bigint,
    description character varying(255),
    quantity numeric(14,3) DEFAULT '0'::numeric NOT NULL,
    unit_price numeric(16,2) DEFAULT '0'::numeric NOT NULL,
    line_total numeric(16,2) DEFAULT '0'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_completion_act_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_completion_act_lines_id_seq OWNED BY cm_completion_act_lines.id;

CREATE TABLE cm_completion_acts (
    id bigint NOT NULL,
    act_no character varying(30) NOT NULL,
    contract_id bigint NOT NULL,
    act_date date NOT NULL,
    period_from date,
    period_to date,
    total_amount numeric(16,2) DEFAULT '0'::numeric NOT NULL,
    status character varying(20) DEFAULT 'draft'::character varying NOT NULL,
    accepted_by character varying(255),
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_completion_acts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_completion_acts_id_seq OWNED BY cm_completion_acts.id;

CREATE TABLE cm_contract_lines (
    id bigint NOT NULL,
    contract_id bigint NOT NULL,
    item_id bigint,
    description character varying(255),
    unit character varying(20) DEFAULT 'pcs'::character varying NOT NULL,
    quantity numeric(14,3) DEFAULT '1'::numeric NOT NULL,
    unit_price numeric(16,2) DEFAULT '0'::numeric NOT NULL,
    line_total numeric(16,2) DEFAULT '0'::numeric NOT NULL,
    delivery_date date,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_contract_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_contract_lines_id_seq OWNED BY cm_contract_lines.id;

CREATE TABLE cm_contract_parties (
    id bigint NOT NULL,
    contract_id bigint NOT NULL,
    role character varying(30) DEFAULT 'contractor'::character varying NOT NULL,
    customer_id bigint,
    supplier_id bigint,
    name character varying(255) NOT NULL,
    register_no character varying(50),
    address character varying(255),
    signatory character varying(255),
    signatory_position character varying(255),
    email character varying(255),
    phone character varying(50),
    share_pct numeric(5,2),
    is_lead boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_contract_parties_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_contract_parties_id_seq OWNED BY cm_contract_parties.id;

CREATE TABLE cm_contract_penalties (
    id bigint NOT NULL,
    contract_id bigint NOT NULL,
    penalty_type_id bigint,
    basis character varying(20) DEFAULT 'per_day_pct'::character varying NOT NULL,
    rate numeric(10,4) DEFAULT '0'::numeric NOT NULL,
    cap_pct numeric(5,2),
    description character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_contract_penalties_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_contract_penalties_id_seq OWNED BY cm_contract_penalties.id;

CREATE TABLE cm_contract_terms (
    id bigint NOT NULL,
    contract_id bigint NOT NULL,
    template_id bigint,
    clause_no character varying(20),
    category character varying(30) DEFAULT 'general'::character varying NOT NULL,
    title character varying(255) NOT NULL,
    body text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_contract_terms_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_contract_terms_id_seq OWNED BY cm_contract_terms.id;

CREATE TABLE cm_contract_types (
    id bigint NOT NULL,
    code character varying(30) NOT NULL,
    name character varying(255) NOT NULL,
    direction character varying(20) DEFAULT 'purchase'::character varying NOT NULL,
    default_months smallint,
    requires_collateral boolean DEFAULT false NOT NULL,
    collateral_pct numeric(5,2),
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_contract_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_contract_types_id_seq OWNED BY cm_contract_types.id;

CREATE TABLE cm_contracts (
    id bigint NOT NULL,
    contract_no character varying(30) NOT NULL,
    title character varying(255) NOT NULL,
    contract_type_id bigint,
    direction character varying(20) DEFAULT 'purchase'::character varying NOT NULL,
    status_id bigint,
    owner_id bigint,
    department character varying(255),
    start_date date,
    end_date date,
    original_end_date date,
    signed_on date,
    currency character varying(3) DEFAULT 'MNT'::character varying NOT NULL,
    total_amount numeric(16,2) DEFAULT '0'::numeric NOT NULL,
    amended_amount numeric(16,2) DEFAULT '0'::numeric NOT NULL,
    advance_pct numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    retention_pct numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    payment_terms_days smallint DEFAULT '30'::smallint NOT NULL,
    description text,
    notes text,
    terminated_on date,
    completed_on date,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_contracts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_contracts_id_seq OWNED BY cm_contracts.id;

CREATE TABLE cm_extensions (
    id bigint NOT NULL,
    ext_no character varying(30) NOT NULL,
    contract_id bigint NOT NULL,
    kind character varying(20) DEFAULT 'time'::character varying NOT NULL,
    signed_on date,
    old_end_date date,
    new_end_date date,
    amount_change numeric(16,2) DEFAULT '0'::numeric NOT NULL,
    reason text,
    status character varying(20) DEFAULT 'draft'::character varying NOT NULL,
    applied_on date,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_extensions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_extensions_id_seq OWNED BY cm_extensions.id;

CREATE TABLE cm_fines (
    id bigint NOT NULL,
    fine_no character varying(30) NOT NULL,
    contract_id bigint NOT NULL,
    penalty_id bigint,
    party_id bigint,
    imposed_on date NOT NULL,
    reason character varying(255) NOT NULL,
    basis character varying(20) DEFAULT 'per_day_pct'::character varying NOT NULL,
    base_amount numeric(16,2) DEFAULT '0'::numeric NOT NULL,
    days_late integer DEFAULT 0 NOT NULL,
    rate numeric(10,4) DEFAULT '0'::numeric NOT NULL,
    cap_pct numeric(5,2),
    amount numeric(16,2) DEFAULT '0'::numeric NOT NULL,
    status character varying(20) DEFAULT 'imposed'::character varying NOT NULL,
    paid_on date,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_fines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_fines_id_seq OWNED BY cm_fines.id;

CREATE TABLE cm_payment_schedules (
    id bigint NOT NULL,
    contract_id bigint NOT NULL,
    milestone character varying(255) NOT NULL,
    kind character varying(20) DEFAULT 'progress'::character varying NOT NULL,
    due_date date,
    pct numeric(5,2),
    amount numeric(16,2) DEFAULT '0'::numeric NOT NULL,
    notes character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_payment_schedules_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_payment_schedules_id_seq OWNED BY cm_payment_schedules.id;

CREATE TABLE cm_payments (
    id bigint NOT NULL,
    payment_no character varying(30) NOT NULL,
    contract_id bigint NOT NULL,
    schedule_id bigint,
    act_id bigint,
    paid_on date NOT NULL,
    amount numeric(16,2) NOT NULL,
    method character varying(20) DEFAULT 'bank transfer'::character varying NOT NULL,
    reference character varying(255),
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_payments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_payments_id_seq OWNED BY cm_payments.id;

CREATE TABLE cm_penalty_types (
    id bigint NOT NULL,
    code character varying(30) NOT NULL,
    name character varying(255) NOT NULL,
    kind character varying(30) DEFAULT 'late_delivery'::character varying NOT NULL,
    basis character varying(20) DEFAULT 'per_day_pct'::character varying NOT NULL,
    rate numeric(10,4) DEFAULT '0'::numeric NOT NULL,
    cap_pct numeric(5,2),
    description text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_penalty_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_penalty_types_id_seq OWNED BY cm_penalty_types.id;

CREATE TABLE cm_performance_reviews (
    id bigint NOT NULL,
    contract_id bigint NOT NULL,
    party_id bigint,
    review_date date NOT NULL,
    quality smallint,
    timeliness smallint,
    cost smallint,
    communication smallint,
    overall numeric(3,1),
    comments text,
    reviewer_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_performance_reviews_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_performance_reviews_id_seq OWNED BY cm_performance_reviews.id;

CREATE TABLE cm_progress_reports (
    id bigint NOT NULL,
    contract_id bigint NOT NULL,
    report_date date NOT NULL,
    progress_pct smallint DEFAULT '0'::smallint NOT NULL,
    health character varying(20) DEFAULT 'on_track'::character varying NOT NULL,
    work_done text,
    issues text,
    next_steps text,
    owner_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_progress_reports_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_progress_reports_id_seq OWNED BY cm_progress_reports.id;

CREATE TABLE cm_term_templates (
    id bigint NOT NULL,
    code character varying(30) NOT NULL,
    category character varying(30) DEFAULT 'general'::character varying NOT NULL,
    title character varying(255) NOT NULL,
    body text NOT NULL,
    is_standard boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_term_templates_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_term_templates_id_seq OWNED BY cm_term_templates.id;

CREATE TABLE cm_terminations (
    id bigint NOT NULL,
    termination_no character varying(30) NOT NULL,
    contract_id bigint NOT NULL,
    notice_date date,
    terminated_on date NOT NULL,
    initiated_by character varying(20) DEFAULT 'mutual'::character varying NOT NULL,
    reason_kind character varying(30) DEFAULT 'mutual'::character varying NOT NULL,
    reason text,
    settlement_amount numeric(16,2) DEFAULT '0'::numeric NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cm_terminations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cm_terminations_id_seq OWNED BY cm_terminations.id;

CREATE TABLE companies (
    id bigint NOT NULL,
    registry_number character varying(7) NOT NULL,
    name character varying(255) NOT NULL,
    status character varying(20) NOT NULL,
    director_registry_number character varying(10),
    director_name character varying(255),
    checked_at timestamp(0) without time zone NOT NULL,
    frozen_at timestamp(0) without time zone,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE companies_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE companies_id_seq OWNED BY companies.id;

CREATE TABLE company_invites (
    id bigint NOT NULL,
    company_id bigint NOT NULL,
    token_hash character varying(64) NOT NULL,
    can_bid boolean DEFAULT false NOT NULL,
    can_sign boolean DEFAULT false NOT NULL,
    can_manage boolean DEFAULT false NOT NULL,
    created_by bigint NOT NULL,
    expires_at timestamp(0) without time zone NOT NULL,
    used_by bigint,
    used_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE company_invites_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE company_invites_id_seq OWNED BY company_invites.id;

CREATE TABLE company_members (
    id bigint NOT NULL,
    company_id bigint NOT NULL,
    user_id bigint NOT NULL,
    can_bid boolean DEFAULT false NOT NULL,
    can_sign boolean DEFAULT false NOT NULL,
    can_manage boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE company_members_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE company_members_id_seq OWNED BY company_members.id;

CREATE TABLE config (
    id bigint NOT NULL,
    code character varying(191) NOT NULL,
    description character varying(255),
    value_type character varying(20) DEFAULT 'string'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE config_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE config_id_seq OWNED BY config.id;

CREATE TABLE config_user_value (
    id bigint NOT NULL,
    config_id bigint NOT NULL,
    user_id bigint,
    value text,
    customer_id bigint,
    config_value_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE config_user_value_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE config_user_value_id_seq OWNED BY config_user_value.id;

CREATE TABLE config_value (
    id bigint NOT NULL,
    config_id bigint NOT NULL,
    value character varying(255) NOT NULL,
    description character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE config_value_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE config_value_id_seq OWNED BY config_value.id;

CREATE TABLE content_map (
    id bigint NOT NULL,
    content_id bigint NOT NULL,
    record_id bigint NOT NULL,
    workflow_meta_id bigint NOT NULL,
    param_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE content_map_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE content_map_id_seq OWNED BY content_map.id;

CREATE TABLE contents (
    id bigint NOT NULL,
    physical_path character varying(500) NOT NULL,
    file_name character varying(255) NOT NULL,
    file_extension character varying(20),
    file_size bigint DEFAULT '0'::bigint NOT NULL,
    description text,
    type_id bigint,
    is_public boolean DEFAULT false NOT NULL,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE contents_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE contents_id_seq OWNED BY contents.id;

CREATE TABLE contract_disputes (
    id bigint NOT NULL,
    contract_id bigint NOT NULL,
    opened_by bigint NOT NULL,
    side character varying(10) NOT NULL,
    reason text NOT NULL,
    status character varying(10) DEFAULT 'open'::character varying NOT NULL,
    resolution character varying(10),
    decision text,
    decided_by bigint,
    decided_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE contract_disputes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE contract_disputes_id_seq OWNED BY contract_disputes.id;

CREATE TABLE contract_events (
    id bigint NOT NULL,
    contract_id bigint NOT NULL,
    user_id bigint,
    type character varying(30) NOT NULL,
    from_status character varying(20),
    to_status character varying(20),
    note text,
    created_at timestamp(0) without time zone
);

CREATE SEQUENCE contract_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE contract_events_id_seq OWNED BY contract_events.id;

CREATE TABLE contract_items (
    id bigint NOT NULL,
    contract_id bigint NOT NULL,
    "position" integer DEFAULT 0 NOT NULL,
    name character varying(255) NOT NULL,
    description text,
    quantity numeric(15,3) DEFAULT '1'::numeric NOT NULL,
    unit character varying(20),
    unit_price numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    amount numeric(15,2) DEFAULT '0'::numeric NOT NULL
);

CREATE SEQUENCE contract_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE contract_items_id_seq OWNED BY contract_items.id;

CREATE TABLE contract_signatures (
    id bigint NOT NULL,
    contract_id bigint NOT NULL,
    side character varying(10) NOT NULL,
    user_id bigint NOT NULL,
    registry_number character varying(20) NOT NULL,
    verified_name character varying(255) NOT NULL,
    version integer NOT NULL,
    signed_at timestamp(0) without time zone NOT NULL
);

CREATE SEQUENCE contract_signatures_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE contract_signatures_id_seq OWNED BY contract_signatures.id;

CREATE TABLE contract_steps (
    id bigint NOT NULL,
    contract_id bigint NOT NULL,
    "position" integer DEFAULT 0 NOT NULL,
    label character varying(255) NOT NULL,
    percent numeric(5,2) NOT NULL,
    amount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    status character varying(20) DEFAULT 'pending'::character varying NOT NULL,
    requested_at timestamp(0) without time zone,
    auto_release_at timestamp(0) without time zone,
    released_at timestamp(0) without time zone,
    note text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE contract_steps_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE contract_steps_id_seq OWNED BY contract_steps.id;

CREATE TABLE contracts (
    id bigint NOT NULL,
    number character varying(20),
    source character varying(20) DEFAULT 'direct'::character varying NOT NULL,
    source_id bigint,
    title character varying(255) NOT NULL,
    buyer_company_id bigint,
    buyer_user_id bigint,
    vendor_company_id bigint,
    vendor_user_id bigint,
    total numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    discount numeric(15,2) DEFAULT '0'::numeric NOT NULL,
    delivery_date date,
    payment_terms text,
    pledge text,
    pledge_amount numeric(15,2),
    middleman character varying(10) DEFAULT 'off'::character varying NOT NULL,
    status character varying(20) DEFAULT 'draft'::character varying NOT NULL,
    version integer DEFAULT 1 NOT NULL,
    pdf_path character varying(255),
    created_by bigint,
    signed_at timestamp(0) without time zone,
    completed_at timestamp(0) without time zone,
    cancelled_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE contracts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE contracts_id_seq OWNED BY contracts.id;

CREATE TABLE crm_activities (
    id bigint NOT NULL,
    customer_id bigint,
    lead_id bigint,
    opportunity_id bigint,
    kind character varying(20) DEFAULT 'call'::character varying NOT NULL,
    subject character varying(255) NOT NULL,
    details text,
    activity_at timestamp(0) without time zone NOT NULL,
    duration_min integer,
    outcome character varying(255),
    owner_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_activities_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_activities_id_seq OWNED BY crm_activities.id;

CREATE TABLE crm_addresses (
    id bigint NOT NULL,
    customer_id bigint NOT NULL,
    kind character varying(20) DEFAULT 'office'::character varying NOT NULL,
    line1 character varying(255) NOT NULL,
    district character varying(255),
    city character varying(255),
    country character varying(255) DEFAULT 'Mongolia'::character varying NOT NULL,
    postal_code character varying(20),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_addresses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_addresses_id_seq OWNED BY crm_addresses.id;

CREATE TABLE crm_complaints (
    id bigint NOT NULL,
    complaint_no character varying(30) NOT NULL,
    customer_id bigint NOT NULL,
    subject character varying(255) NOT NULL,
    description text,
    category character varying(20),
    severity character varying(20) DEFAULT 'medium'::character varying NOT NULL,
    assignee_id bigint,
    received_on date NOT NULL,
    due_on date,
    resolved_on date,
    resolution text,
    status_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_complaints_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_complaints_id_seq OWNED BY crm_complaints.id;

CREATE TABLE crm_contacts (
    id bigint NOT NULL,
    customer_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    "position" character varying(255),
    email character varying(255),
    phone character varying(50),
    is_primary boolean DEFAULT false NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_contacts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_contacts_id_seq OWNED BY crm_contacts.id;

CREATE TABLE crm_customer_categories (
    id bigint NOT NULL,
    code character varying(30) NOT NULL,
    name character varying(255) NOT NULL,
    discount_pct numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_customer_categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_customer_categories_id_seq OWNED BY crm_customer_categories.id;

CREATE TABLE crm_customer_type_dtl (
    id bigint NOT NULL,
    customer_id bigint NOT NULL,
    customer_type_id bigint NOT NULL,
    since date,
    notes character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_customer_type_dtl_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_customer_type_dtl_id_seq OWNED BY crm_customer_type_dtl.id;

CREATE TABLE crm_customer_types (
    id bigint NOT NULL,
    code character varying(30) NOT NULL,
    name character varying(255) NOT NULL,
    is_supplier boolean DEFAULT false NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_customer_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_customer_types_id_seq OWNED BY crm_customer_types.id;

CREATE TABLE crm_customers (
    id bigint NOT NULL,
    code character varying(30) NOT NULL,
    kind character varying(20) DEFAULT 'company'::character varying NOT NULL,
    name character varying(255) NOT NULL,
    register_no character varying(50),
    category_id bigint,
    status character varying(20) DEFAULT 'active'::character varying NOT NULL,
    owner_id bigint,
    email character varying(255),
    phone character varying(50),
    website character varying(255),
    industry character varying(255),
    is_supplier boolean DEFAULT false NOT NULL,
    supplier_id bigint,
    credit_limit numeric(14,2),
    payment_terms_days integer DEFAULT 30 NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_customers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_customers_id_seq OWNED BY crm_customers.id;

CREATE TABLE crm_feedback (
    id bigint NOT NULL,
    customer_id bigint NOT NULL,
    received_on date NOT NULL,
    channel character varying(20) DEFAULT 'email'::character varying NOT NULL,
    rating smallint,
    contact_name character varying(255),
    comment text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_feedback_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_feedback_id_seq OWNED BY crm_feedback.id;

CREATE TABLE crm_invoice_lines (
    id bigint NOT NULL,
    invoice_id bigint NOT NULL,
    price_line_id bigint,
    item_id bigint,
    description character varying(255),
    quantity numeric(12,2) DEFAULT '1'::numeric NOT NULL,
    unit_price numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    discount_pct numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    line_total numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_invoice_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_invoice_lines_id_seq OWNED BY crm_invoice_lines.id;

CREATE TABLE crm_invoices (
    id bigint NOT NULL,
    invoice_no character varying(30) NOT NULL,
    customer_id bigint NOT NULL,
    sales_order_id bigint,
    invoice_date date NOT NULL,
    due_date date NOT NULL,
    status character varying(20) DEFAULT 'issued'::character varying NOT NULL,
    total_amount numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_invoices_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_invoices_id_seq OWNED BY crm_invoices.id;

CREATE TABLE crm_lead_conversions (
    id bigint NOT NULL,
    lead_id bigint NOT NULL,
    kind character varying(20) DEFAULT 'company'::character varying NOT NULL,
    company_name character varying(255) NOT NULL,
    contact_name character varying(255),
    email character varying(255),
    phone character varying(50),
    category_id bigint,
    owner_id bigint,
    opportunity_name character varying(255) NOT NULL,
    amount numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    expected_close date,
    converted_on date NOT NULL,
    customer_id bigint,
    opportunity_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_lead_conversions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_lead_conversions_id_seq OWNED BY crm_lead_conversions.id;

CREATE TABLE crm_leads (
    id bigint NOT NULL,
    lead_no character varying(30) NOT NULL,
    contact_name character varying(255) NOT NULL,
    company_name character varying(255),
    email character varying(255),
    phone character varying(50),
    source character varying(30) DEFAULT 'website'::character varying NOT NULL,
    status_id bigint,
    owner_id bigint,
    estimated_value numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    notes text,
    customer_id bigint,
    opportunity_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_leads_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_leads_id_seq OWNED BY crm_leads.id;

CREATE TABLE crm_opportunities (
    id bigint NOT NULL,
    opp_no character varying(30) NOT NULL,
    name character varying(255) NOT NULL,
    customer_id bigint NOT NULL,
    lead_id bigint,
    stage character varying(20) DEFAULT 'prospecting'::character varying NOT NULL,
    amount numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    probability smallint DEFAULT '10'::smallint NOT NULL,
    expected_close date,
    owner_id bigint,
    next_step character varying(255),
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_opportunities_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_opportunities_id_seq OWNED BY crm_opportunities.id;

CREATE TABLE crm_payments (
    id bigint NOT NULL,
    payment_no character varying(30) NOT NULL,
    customer_id bigint NOT NULL,
    invoice_id bigint,
    paid_on date NOT NULL,
    amount numeric(14,2) NOT NULL,
    method character varying(20) DEFAULT 'bank transfer'::character varying NOT NULL,
    reference character varying(255),
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_payments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_payments_id_seq OWNED BY crm_payments.id;

CREATE TABLE crm_price_list_lines (
    id bigint NOT NULL,
    price_list_id bigint NOT NULL,
    item_id bigint,
    price numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    min_qty numeric(12,2) DEFAULT '1'::numeric NOT NULL,
    notes character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_price_list_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_price_list_lines_id_seq OWNED BY crm_price_list_lines.id;

CREATE TABLE crm_price_lists (
    id bigint NOT NULL,
    code character varying(30) NOT NULL,
    name character varying(255) NOT NULL,
    customer_category_id bigint,
    currency character varying(3) DEFAULT 'MNT'::character varying NOT NULL,
    valid_from date,
    valid_to date,
    is_active boolean DEFAULT true NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_price_lists_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_price_lists_id_seq OWNED BY crm_price_lists.id;

CREATE TABLE crm_quotation_lines (
    id bigint NOT NULL,
    quotation_id bigint NOT NULL,
    price_line_id bigint,
    item_id bigint,
    description character varying(255),
    quantity numeric(12,2) DEFAULT '1'::numeric NOT NULL,
    unit_price numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    discount_pct numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    line_total numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_quotation_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_quotation_lines_id_seq OWNED BY crm_quotation_lines.id;

CREATE TABLE crm_quotations (
    id bigint NOT NULL,
    quote_no character varying(30) NOT NULL,
    doc_type character varying(20) DEFAULT 'quotation'::character varying NOT NULL,
    title character varying(255) NOT NULL,
    customer_id bigint NOT NULL,
    opportunity_id bigint,
    contact_name character varying(255),
    issue_date date NOT NULL,
    valid_until date,
    owner_id bigint,
    status_id bigint,
    total_amount numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    intro text,
    terms text,
    notes text,
    sales_order_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_quotations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_quotations_id_seq OWNED BY crm_quotations.id;

CREATE TABLE crm_sales_order_lines (
    id bigint NOT NULL,
    sales_order_id bigint NOT NULL,
    price_line_id bigint,
    item_id bigint,
    description character varying(255),
    quantity numeric(12,2) DEFAULT '1'::numeric NOT NULL,
    unit_price numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    discount_pct numeric(5,2) DEFAULT '0'::numeric NOT NULL,
    line_total numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_sales_order_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_sales_order_lines_id_seq OWNED BY crm_sales_order_lines.id;

CREATE TABLE crm_sales_orders (
    id bigint NOT NULL,
    so_number character varying(30) NOT NULL,
    customer_id bigint NOT NULL,
    quotation_id bigint,
    order_date date NOT NULL,
    delivery_date date,
    owner_id bigint,
    status character varying(20) DEFAULT 'open'::character varying NOT NULL,
    total_amount numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_sales_orders_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_sales_orders_id_seq OWNED BY crm_sales_orders.id;

CREATE TABLE crm_task_reminders (
    id bigint NOT NULL,
    task_id bigint NOT NULL,
    customer_id bigint,
    owner_id bigint,
    title character varying(255) NOT NULL,
    due_on date NOT NULL,
    reminded_on date NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_task_reminders_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_task_reminders_id_seq OWNED BY crm_task_reminders.id;

CREATE TABLE crm_tasks (
    id bigint NOT NULL,
    title character varying(255) NOT NULL,
    customer_id bigint,
    opportunity_id bigint,
    due_on date NOT NULL,
    owner_id bigint,
    priority character varying(20) DEFAULT 'normal'::character varying NOT NULL,
    status character varying(20) DEFAULT 'open'::character varying NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE crm_tasks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE crm_tasks_id_seq OWNED BY crm_tasks.id;

CREATE TABLE customer_domains (
    id bigint NOT NULL,
    domain character varying(255) NOT NULL,
    customer_id bigint NOT NULL
);

CREATE SEQUENCE customer_domains_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE customer_domains_id_seq OWNED BY customer_domains.id;

CREATE TABLE customer_invites (
    id bigint NOT NULL,
    customer_id bigint NOT NULL,
    code character varying(8) NOT NULL,
    role_ids json NOT NULL,
    created_by bigint,
    expires_at timestamp(0) without time zone,
    max_uses integer,
    uses integer DEFAULT 0 NOT NULL,
    revoked_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE customer_invites_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE customer_invites_id_seq OWNED BY customer_invites.id;

CREATE TABLE customer_users (
    id bigint NOT NULL,
    customer_id bigint NOT NULL,
    user_id bigint NOT NULL,
    invite_id bigint,
    theme_meta_id bigint,
    joined_at timestamp(0) without time zone
);

CREATE SEQUENCE customer_users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE customer_users_id_seq OWNED BY customer_users.id;

CREATE TABLE customers (
    id bigint NOT NULL,
    code character varying(40) NOT NULL,
    name character varying(255) NOT NULL,
    schema_name character varying(64) NOT NULL,
    files_folder character varying(255),
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE customers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE customers_id_seq OWNED BY customers.id;

CREATE TABLE cx_invoice_lines (
    id bigint NOT NULL,
    invoice_id bigint NOT NULL,
    item character varying(120) NOT NULL,
    description text,
    qty numeric(12,2) DEFAULT '1'::numeric NOT NULL,
    price numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    amount numeric(14,2),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cx_invoice_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cx_invoice_lines_id_seq OWNED BY cx_invoice_lines.id;

CREATE TABLE cx_invoices (
    id bigint NOT NULL,
    invoice_no character varying(30) NOT NULL,
    invoice_date date NOT NULL,
    customer character varying(120) NOT NULL,
    technicians character varying(255),
    period_from date,
    period_to date,
    jobs integer,
    job_numbers text,
    total numeric(14,2),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cx_invoices_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cx_invoices_id_seq OWNED BY cx_invoices.id;

CREATE TABLE cx_service_jobs (
    id bigint NOT NULL,
    job_no character varying(30) NOT NULL,
    job_date date NOT NULL,
    customer character varying(120) NOT NULL,
    technician character varying(120) NOT NULL,
    item character varying(120) NOT NULL,
    description character varying(255),
    qty numeric(12,2) DEFAULT '1'::numeric NOT NULL,
    price numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    status character varying(20) DEFAULT 'done'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE cx_service_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE cx_service_jobs_id_seq OWNED BY cx_service_jobs.id;

CREATE TABLE design_imports (
    id bigint NOT NULL,
    uid character varying(40) NOT NULL,
    integration_id bigint,
    provider character varying(20) NOT NULL,
    source_key character varying(200) NOT NULL,
    source_node character varying(200),
    source_url character varying(1000),
    name character varying(255) NOT NULL,
    format character varying(8) NOT NULL,
    scale numeric(4,2),
    path character varying(255) NOT NULL,
    mime character varying(60) NOT NULL,
    size integer DEFAULT 0 NOT NULL,
    width integer,
    height integer,
    synced_at timestamp(0) without time zone,
    last_error text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE design_imports_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE design_imports_id_seq OWNED BY design_imports.id;

CREATE TABLE eam_accounts (
    id bigint NOT NULL,
    code character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    kind character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE eam_accounts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE eam_accounts_id_seq OWNED BY eam_accounts.id;

CREATE TABLE eam_asset_transactions (
    id bigint NOT NULL,
    txn_no character varying(255) NOT NULL,
    txn_type character varying(255) NOT NULL,
    asset_id bigint NOT NULL,
    work_order_id bigint,
    txn_date date NOT NULL,
    period character varying(7),
    amount numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    new_value numeric(14,2),
    offset_account character varying(255),
    book_value_before numeric(14,2),
    reserve_amount numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    pl_amount numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    book_value_after numeric(14,2),
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    posted_on date,
    posted_by bigint,
    reason character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    counterparty character varying(255),
    invoice_no character varying(255),
    cost_out numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    depreciation_out numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    impairment_out numeric(14,2) DEFAULT '0'::numeric NOT NULL
);

CREATE SEQUENCE eam_asset_transactions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE eam_asset_transactions_id_seq OWNED BY eam_asset_transactions.id;

CREATE TABLE eam_asset_transfers (
    id bigint NOT NULL,
    asset_id bigint NOT NULL,
    from_location_id bigint,
    to_location_id bigint NOT NULL,
    moved_on date NOT NULL,
    assigned_to character varying(255),
    reason character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE eam_asset_transfers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE eam_asset_transfers_id_seq OWNED BY eam_asset_transfers.id;

CREATE TABLE eam_assets (
    id bigint NOT NULL,
    asset_tag character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    category_id bigint,
    location_id bigint,
    serial_no character varying(255),
    manufacturer character varying(255),
    model character varying(255),
    purchase_date date,
    purchase_cost numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    salvage_value numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    useful_life_years integer,
    warranty_until date,
    status character varying(255) DEFAULT 'in service'::character varying NOT NULL,
    condition character varying(255) DEFAULT 'good'::character varying NOT NULL,
    criticality character varying(255) DEFAULT 'medium'::character varying NOT NULL,
    department character varying(255),
    assigned_to character varying(255),
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    capitalized_on date,
    capitalized_cost numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    revaluation_amount numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    accumulated_depreciation numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    accumulated_impairment numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    revaluation_surplus numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    carrying_amount numeric(14,2) GENERATED ALWAYS AS ((((capitalized_cost + revaluation_amount) - accumulated_depreciation) - accumulated_impairment)) STORED NOT NULL,
    disposed_on date
);

CREATE SEQUENCE eam_assets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE eam_assets_id_seq OWNED BY eam_assets.id;

CREATE TABLE eam_audit_lines (
    id bigint NOT NULL,
    audit_id bigint NOT NULL,
    asset_id bigint NOT NULL,
    found boolean DEFAULT true NOT NULL,
    condition character varying(20),
    note character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE eam_audit_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE eam_audit_lines_id_seq OWNED BY eam_audit_lines.id;

CREATE TABLE eam_audits (
    id bigint NOT NULL,
    audit_no character varying(30) NOT NULL,
    audit_date date NOT NULL,
    location_id bigint,
    auditor character varying(120),
    status character varying(20) DEFAULT 'open'::character varying NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE eam_audits_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE eam_audits_id_seq OWNED BY eam_audits.id;

CREATE TABLE eam_categories (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    useful_life_years integer DEFAULT 5 NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE eam_categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE eam_categories_id_seq OWNED BY eam_categories.id;

CREATE TABLE eam_journal_entries (
    id bigint NOT NULL,
    transaction_id bigint NOT NULL,
    asset_id bigint NOT NULL,
    entry_date date NOT NULL,
    account_code character varying(255) NOT NULL,
    txn_type character varying(255) NOT NULL,
    debit numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    credit numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    memo character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE eam_journal_entries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE eam_journal_entries_id_seq OWNED BY eam_journal_entries.id;

CREATE TABLE eam_locations (
    id bigint NOT NULL,
    code character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    kind character varying(255) DEFAULT 'building'::character varying NOT NULL,
    address character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    parent_id bigint
);

CREATE SEQUENCE eam_locations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE eam_locations_id_seq OWNED BY eam_locations.id;

CREATE TABLE eam_meter_readings (
    id bigint NOT NULL,
    asset_id bigint NOT NULL,
    read_on date NOT NULL,
    meter character varying(255) DEFAULT 'hours'::character varying NOT NULL,
    value numeric(14,2) NOT NULL,
    read_by character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE eam_meter_readings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE eam_meter_readings_id_seq OWNED BY eam_meter_readings.id;

CREATE TABLE eam_pm_plans (
    id bigint NOT NULL,
    asset_id bigint NOT NULL,
    title character varying(255) NOT NULL,
    type character varying(255) DEFAULT 'preventive'::character varying NOT NULL,
    priority character varying(255) DEFAULT 'medium'::character varying NOT NULL,
    interval_days integer DEFAULT 30 NOT NULL,
    next_due date NOT NULL,
    last_done date,
    technician character varying(255),
    task_list text,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE eam_pm_plans_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE eam_pm_plans_id_seq OWNED BY eam_pm_plans.id;

CREATE TABLE eam_posting_rules (
    id bigint NOT NULL,
    txn_type character varying(255) NOT NULL,
    part character varying(255) NOT NULL,
    debit_account character varying(255) NOT NULL,
    credit_account character varying(255) NOT NULL,
    description character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE eam_posting_rules_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE eam_posting_rules_id_seq OWNED BY eam_posting_rules.id;

CREATE TABLE eam_work_order_parts (
    id bigint NOT NULL,
    work_order_id bigint NOT NULL,
    part_name character varying(255) NOT NULL,
    quantity numeric(10,2) DEFAULT '1'::numeric NOT NULL,
    unit_cost numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE eam_work_order_parts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE eam_work_order_parts_id_seq OWNED BY eam_work_order_parts.id;

CREATE TABLE eam_work_orders (
    id bigint NOT NULL,
    wo_no character varying(255) NOT NULL,
    asset_id bigint NOT NULL,
    pm_plan_id bigint,
    title character varying(255) NOT NULL,
    type character varying(255) DEFAULT 'corrective'::character varying NOT NULL,
    priority character varying(255) DEFAULT 'medium'::character varying NOT NULL,
    status character varying(255) DEFAULT 'open'::character varying NOT NULL,
    reported_by character varying(255),
    technician character varying(255),
    reported_on date,
    scheduled_start timestamp(0) without time zone,
    scheduled_end timestamp(0) without time zone,
    completed_on date,
    labor_hours numeric(8,2) DEFAULT '0'::numeric NOT NULL,
    labor_cost numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    parts_cost numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    total_cost numeric(14,2) GENERATED ALWAYS AS ((labor_cost + parts_cost)) STORED NOT NULL,
    description text,
    resolution text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE eam_work_orders_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE eam_work_orders_id_seq OWNED BY eam_work_orders.id;

CREATE TABLE ebarimt_receipts (
    id bigint NOT NULL,
    integration_id bigint,
    meta_id bigint NOT NULL,
    record_id character varying(64) NOT NULL,
    type character varying(16) NOT NULL,
    customer_tin character varying(14),
    customer_name character varying(255),
    consumer_no character varying(16),
    total_amount numeric(18,2) NOT NULL,
    total_vat numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    total_city_tax numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    payment_code character varying(16) DEFAULT 'CASH'::character varying NOT NULL,
    status character varying(16) DEFAULT 'issued'::character varying NOT NULL,
    receipt_id character varying(40),
    lottery character varying(32),
    qr_data text,
    receipt_date character varying(32),
    items json,
    error text,
    returned_at timestamp(0) without time zone,
    returned_by bigint,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE ebarimt_receipts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE ebarimt_receipts_id_seq OWNED BY ebarimt_receipts.id;

CREATE TABLE escrow_entries (
    id bigint NOT NULL,
    contract_id bigint NOT NULL,
    contract_step_id bigint NOT NULL,
    payment_id bigint,
    type character varying(10) NOT NULL,
    amount numeric(15,2) NOT NULL,
    user_id bigint,
    note text,
    created_at timestamp(0) without time zone
);

CREATE SEQUENCE escrow_entries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE escrow_entries_id_seq OWNED BY escrow_entries.id;

CREATE TABLE exchange_rates (
    id bigint NOT NULL,
    rate_date date NOT NULL,
    currency character varying(8) NOT NULL,
    rate numeric(20,6) NOT NULL,
    source character varying(32) DEFAULT 'mongolbank'::character varying NOT NULL,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE exchange_rates_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE exchange_rates_id_seq OWNED BY exchange_rates.id;

CREATE TABLE failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection character varying(255) NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);

CREATE SEQUENCE failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE failed_jobs_id_seq OWNED BY failed_jobs.id;

CREATE TABLE integrations (
    id bigint NOT NULL,
    provider character varying(32) NOT NULL,
    name character varying(255) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    settings json,
    secrets text,
    last_used_at timestamp(0) without time zone,
    last_error text,
    last_error_at timestamp(0) without time zone,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE integrations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE integrations_id_seq OWNED BY integrations.id;

CREATE TABLE job_batches (
    id character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    total_jobs integer NOT NULL,
    pending_jobs integer NOT NULL,
    failed_jobs integer NOT NULL,
    failed_job_ids text NOT NULL,
    options text,
    cancelled_at integer,
    created_at integer NOT NULL,
    finished_at integer
);

CREATE TABLE jobs (
    id bigint NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at integer,
    available_at integer NOT NULL,
    created_at integer NOT NULL
);

CREATE SEQUENCE jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE jobs_id_seq OWNED BY jobs.id;

CREATE TABLE languages (
    id bigint NOT NULL,
    code character varying(10) NOT NULL,
    name character varying(100) NOT NULL,
    is_source boolean DEFAULT false NOT NULL,
    is_default boolean DEFAULT false NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    order_number integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE languages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE languages_id_seq OWNED BY languages.id;

CREATE TABLE lms_courses (
    id bigint NOT NULL,
    code character varying(255) NOT NULL,
    title character varying(255) NOT NULL,
    category character varying(255),
    level character varying(255) DEFAULT 'beginner'::character varying NOT NULL,
    instructor_id bigint,
    start_date date,
    end_date date,
    capacity integer DEFAULT 20 NOT NULL,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    description text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE lms_courses_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE lms_courses_id_seq OWNED BY lms_courses.id;

CREATE TABLE lms_enrollments (
    id bigint NOT NULL,
    student_id bigint NOT NULL,
    course_id bigint NOT NULL,
    enrolled_on date NOT NULL,
    progress integer DEFAULT 0 NOT NULL,
    status character varying(255) DEFAULT 'enrolled'::character varying NOT NULL,
    grade numeric(5,2),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE lms_enrollments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE lms_enrollments_id_seq OWNED BY lms_enrollments.id;

CREATE TABLE lms_instructors (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255),
    expertise character varying(255),
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE lms_instructors_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE lms_instructors_id_seq OWNED BY lms_instructors.id;

CREATE TABLE lms_lessons (
    id bigint NOT NULL,
    course_id bigint NOT NULL,
    title character varying(255) NOT NULL,
    kind character varying(255) DEFAULT 'video'::character varying NOT NULL,
    duration_minutes integer DEFAULT 30 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE lms_lessons_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE lms_lessons_id_seq OWNED BY lms_lessons.id;

CREATE TABLE lms_sessions (
    id bigint NOT NULL,
    course_id bigint NOT NULL,
    title character varying(255) NOT NULL,
    kind character varying(255) DEFAULT 'lecture'::character varying NOT NULL,
    starts_at timestamp(0) without time zone NOT NULL,
    ends_at timestamp(0) without time zone,
    location character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE lms_sessions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE lms_sessions_id_seq OWNED BY lms_sessions.id;

CREATE TABLE lms_students (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255),
    department character varying(255),
    joined_on date,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE lms_students_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE lms_students_id_seq OWNED BY lms_students.id;

CREATE TABLE market_bid_lines (
    id bigint NOT NULL,
    bid_id bigint NOT NULL,
    tender_item_id bigint NOT NULL,
    price numeric(18,2) NOT NULL,
    quantity numeric(15,3),
    lead_time_days integer,
    amount numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE market_bid_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE market_bid_lines_id_seq OWNED BY market_bid_lines.id;

CREATE TABLE market_bid_specs (
    id bigint NOT NULL,
    bid_id bigint NOT NULL,
    tender_spec_id bigint NOT NULL,
    value character varying(255),
    claim character varying(10) DEFAULT 'meets'::character varying NOT NULL,
    content_id bigint,
    override_claim character varying(10),
    override_by bigint,
    override_note text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE market_bid_specs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE market_bid_specs_id_seq OWNED BY market_bid_specs.id;

CREATE TABLE market_bids (
    id bigint NOT NULL,
    tender_id bigint NOT NULL,
    company_id bigint,
    user_id bigint,
    submitted_by bigint NOT NULL,
    round integer DEFAULT 1 NOT NULL,
    status character varying(15) DEFAULT 'draft'::character varying NOT NULL,
    valid_until date,
    total numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    lead_time_days integer,
    quality_score numeric(6,2),
    ruled_out_reason text,
    overturned boolean DEFAULT false NOT NULL,
    shortlisted boolean DEFAULT false NOT NULL,
    submitted_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE market_bids_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE market_bids_id_seq OWNED BY market_bids.id;

CREATE TABLE market_categories (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    parent_id bigint,
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE market_categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE market_categories_id_seq OWNED BY market_categories.id;

CREATE TABLE market_category_follows (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    category_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE market_category_follows_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE market_category_follows_id_seq OWNED BY market_category_follows.id;

CREATE TABLE market_category_specs (
    id bigint NOT NULL,
    category_id bigint NOT NULL,
    "position" integer DEFAULT 0 NOT NULL,
    label character varying(255) NOT NULL,
    kind character varying(10) DEFAULT 'text'::character varying NOT NULL,
    operator character varying(5),
    value character varying(255),
    unit character varying(30),
    must boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE market_category_specs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE market_category_specs_id_seq OWNED BY market_category_specs.id;

CREATE TABLE market_fees (
    id bigint NOT NULL,
    kind character varying(20) NOT NULL,
    mode character varying(10) NOT NULL,
    amount numeric(15,2) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE market_fees_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE market_fees_id_seq OWNED BY market_fees.id;

CREATE TABLE market_tender_applications (
    id bigint NOT NULL,
    tender_id bigint NOT NULL,
    company_id bigint,
    user_id bigint,
    applicant_user_id bigint NOT NULL,
    note text,
    content_ids json,
    status character varying(10) DEFAULT 'pending'::character varying NOT NULL,
    reason text,
    decided_by bigint,
    decided_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE market_tender_applications_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE market_tender_applications_id_seq OWNED BY market_tender_applications.id;

CREATE TABLE market_tender_awards (
    id bigint NOT NULL,
    tender_id bigint NOT NULL,
    bid_id bigint NOT NULL,
    tender_item_id bigint,
    quantity numeric(15,3),
    amount numeric(18,2) DEFAULT '0'::numeric NOT NULL,
    contract_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE market_tender_awards_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE market_tender_awards_id_seq OWNED BY market_tender_awards.id;

CREATE TABLE market_tender_events (
    id bigint NOT NULL,
    tender_id bigint NOT NULL,
    user_id bigint,
    type character varying(30) NOT NULL,
    note text,
    data json,
    created_at timestamp(0) without time zone
);

CREATE SEQUENCE market_tender_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE market_tender_events_id_seq OWNED BY market_tender_events.id;

CREATE TABLE market_tender_files (
    id bigint NOT NULL,
    tender_id bigint NOT NULL,
    tender_item_id bigint,
    content_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE market_tender_files_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE market_tender_files_id_seq OWNED BY market_tender_files.id;

CREATE TABLE market_tender_items (
    id bigint NOT NULL,
    tender_id bigint NOT NULL,
    "position" integer DEFAULT 0 NOT NULL,
    name character varying(255) NOT NULL,
    quantity numeric(15,3),
    unit character varying(30),
    category_id bigint,
    description text,
    budget numeric(18,2),
    show_budget boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE market_tender_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE market_tender_items_id_seq OWNED BY market_tender_items.id;

CREATE TABLE market_tender_messages (
    id bigint NOT NULL,
    tender_id bigint NOT NULL,
    bid_id bigint NOT NULL,
    user_id bigint NOT NULL,
    side character varying(10) NOT NULL,
    body text NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE market_tender_messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE market_tender_messages_id_seq OWNED BY market_tender_messages.id;

CREATE TABLE market_tender_specs (
    id bigint NOT NULL,
    tender_item_id bigint NOT NULL,
    "position" integer DEFAULT 0 NOT NULL,
    label character varying(255) NOT NULL,
    kind character varying(10) DEFAULT 'text'::character varying NOT NULL,
    operator character varying(5),
    value character varying(255),
    unit character varying(30),
    must boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE market_tender_specs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE market_tender_specs_id_seq OWNED BY market_tender_specs.id;

CREATE TABLE market_tenders (
    id bigint NOT NULL,
    code character varying(30),
    title character varying(255) NOT NULL,
    type character varying(10) DEFAULT 'goods'::character varying NOT NULL,
    description text,
    organizer_company_id bigint,
    organizer_user_id bigint,
    created_by bigint NOT NULL,
    category_id bigint,
    incoterm character varying(10),
    starts_at timestamp(0) without time zone,
    closes_at timestamp(0) without time zone,
    status character varying(15) DEFAULT 'draft'::character varying NOT NULL,
    rule json,
    round integer DEFAULT 1 NOT NULL,
    final_round_closes_at timestamp(0) without time zone,
    published_at timestamp(0) without time zone,
    cancelled_at timestamp(0) without time zone,
    cancel_reason text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE market_tenders_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE market_tenders_id_seq OWNED BY market_tenders.id;

CREATE TABLE meta_actions (
    id bigint NOT NULL,
    grid_meta_id bigint NOT NULL,
    action character varying(20) NOT NULL,
    label character varying(255) NOT NULL,
    icon_cls character varying(255),
    form_meta_id bigint,
    get_meta_id bigint,
    needs_row boolean DEFAULT false NOT NULL,
    show_in_row boolean DEFAULT false NOT NULL,
    order_number integer DEFAULT 1 NOT NULL,
    json_config json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    show_in_toolbar boolean DEFAULT true NOT NULL
);

CREATE SEQUENCE meta_actions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_actions_id_seq OWNED BY meta_actions.id;

CREATE TABLE meta_apps (
    id bigint NOT NULL,
    meta_id bigint NOT NULL,
    menu_side character varying(16),
    mobile json,
    show_icon boolean,
    show_cover boolean,
    show_background boolean,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE meta_apps_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_apps_id_seq OWNED BY meta_apps.id;

CREATE TABLE meta_calendars (
    id bigint NOT NULL,
    meta_id bigint NOT NULL,
    default_view character varying(8),
    day_start smallint,
    day_end smallint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE meta_calendars_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_calendars_id_seq OWNED BY meta_calendars.id;

CREATE TABLE meta_datagrids (
    id bigint NOT NULL,
    meta_id bigint NOT NULL,
    sort json,
    group_by json,
    frozen_columns smallint,
    row_numbers boolean,
    row_height character varying(16),
    row_actions boolean,
    pagination boolean,
    page_size integer,
    page_sizes json,
    height integer,
    width integer,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE meta_datagrids_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_datagrids_id_seq OWNED BY meta_datagrids.id;

CREATE TABLE meta_forms (
    id bigint NOT NULL,
    meta_id bigint NOT NULL,
    layout character varying(16),
    save_and_add boolean,
    process_main_at json,
    print_meta_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    remove_duplicates boolean
);

CREATE SEQUENCE meta_forms_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_forms_id_seq OWNED BY meta_forms.id;

CREATE TABLE meta_meta_map (
    id bigint NOT NULL,
    src_meta_id bigint NOT NULL,
    trg_meta_id bigint NOT NULL,
    src_path character varying(255),
    trg_path character varying(255),
    src_param_id bigint,
    trg_param_id bigint,
    type character varying(30) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE meta_meta_map_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_meta_map_id_seq OWNED BY meta_meta_map.id;

CREATE TABLE meta_notification_map (
    id bigint NOT NULL,
    notification_id bigint NOT NULL,
    meta_id bigint,
    status_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE meta_notification_map_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_notification_map_id_seq OWNED BY meta_notification_map.id;

CREATE TABLE meta_param_map (
    id bigint NOT NULL,
    meta_map_id bigint NOT NULL,
    src_param_id bigint NOT NULL,
    trg_param_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE meta_param_map_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_param_map_id_seq OWNED BY meta_param_map.id;

CREATE TABLE meta_params (
    id bigint NOT NULL,
    order_number integer NOT NULL,
    field_path character varying(255) NOT NULL,
    param_name character varying(255) NOT NULL,
    column_path character varying(255),
    label_name character varying(255),
    data_type character varying(255) NOT NULL,
    data_mask character varying(255),
    render_type character varying(255),
    icon_cls character varying(255),
    main_meta_id bigint NOT NULL,
    ref_meta_id bigint,
    is_primary boolean DEFAULT false NOT NULL,
    is_show boolean DEFAULT true NOT NULL,
    is_required boolean DEFAULT false NOT NULL,
    is_criteria boolean DEFAULT false NOT NULL,
    is_unique boolean DEFAULT false NOT NULL,
    is_merge boolean DEFAULT false NOT NULL,
    is_select boolean DEFAULT false NOT NULL,
    is_mandatory_criteria boolean DEFAULT false NOT NULL,
    default_value character varying(255),
    min_value character varying(255),
    max_value character varying(255),
    column_width character varying(255),
    expression_string text,
    json_config json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    parent_id bigint,
    display_field character varying(255),
    value_field character varying(255),
    is_label boolean DEFAULT false NOT NULL,
    is_parent boolean DEFAULT false NOT NULL,
    group_type character varying(20),
    "position" character varying(20)
);

CREATE SEQUENCE meta_params_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_params_id_seq OWNED BY meta_params.id;

CREATE TABLE meta_permissions (
    id bigint NOT NULL,
    meta_id bigint NOT NULL,
    role_id bigint NOT NULL,
    can_view boolean DEFAULT true NOT NULL,
    can_create boolean DEFAULT false NOT NULL,
    can_edit boolean DEFAULT false NOT NULL,
    can_delete boolean DEFAULT false NOT NULL
);

CREATE SEQUENCE meta_permissions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_permissions_id_seq OWNED BY meta_permissions.id;

CREATE TABLE meta_process_behaviour (
    id bigint NOT NULL,
    workflow_id bigint NOT NULL,
    source_path character varying(255) NOT NULL,
    target_path character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE meta_process_behaviour_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_process_behaviour_id_seq OWNED BY meta_process_behaviour.id;

CREATE TABLE meta_process_transition (
    id bigint NOT NULL,
    main_process_id bigint NOT NULL,
    source_id bigint,
    target_id bigint NOT NULL,
    criteria json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE meta_process_transition_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_process_transition_id_seq OWNED BY meta_process_transition.id;

CREATE TABLE meta_process_workflow (
    id bigint NOT NULL,
    main_process_id bigint NOT NULL,
    process_id bigint NOT NULL,
    order_number integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    pos_x integer,
    pos_y integer
);

CREATE SEQUENCE meta_process_workflow_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_process_workflow_id_seq OWNED BY meta_process_workflow.id;

CREATE TABLE meta_schedules (
    id bigint NOT NULL,
    schedule_id bigint NOT NULL,
    process_id bigint NOT NULL,
    view_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE meta_schedules_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_schedules_id_seq OWNED BY meta_schedules.id;

CREATE TABLE meta_shares (
    id bigint NOT NULL,
    meta_id bigint NOT NULL,
    user_id bigint NOT NULL,
    shared_by bigint,
    created_at timestamp(0) without time zone
);

CREATE SEQUENCE meta_shares_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_shares_id_seq OWNED BY meta_shares.id;

CREATE TABLE meta_stars (
    user_id bigint NOT NULL,
    meta_id bigint NOT NULL,
    created_at timestamp(0) without time zone
);

CREATE TABLE meta_structures (
    id bigint NOT NULL,
    meta_id bigint NOT NULL,
    table_name character varying(255) NOT NULL,
    columns json NOT NULL,
    applied_at timestamp(0) without time zone,
    applied_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE meta_structures_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_structures_id_seq OWNED BY meta_structures.id;

CREATE TABLE meta_styles (
    id bigint NOT NULL,
    meta_id bigint NOT NULL,
    param_id bigint,
    order_number integer DEFAULT 1 NOT NULL,
    criteria text,
    text_style character varying(32),
    text_color character varying(16),
    background_color character varying(16),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE meta_styles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_styles_id_seq OWNED BY meta_styles.id;

CREATE TABLE meta_tag_map (
    id bigint NOT NULL,
    meta_id bigint NOT NULL,
    tag_id bigint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE meta_tag_map_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_tag_map_id_seq OWNED BY meta_tag_map.id;

CREATE TABLE meta_types (
    id bigint NOT NULL,
    code character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    is_active boolean DEFAULT true NOT NULL,
    description text,
    parent_id bigint
);

CREATE SEQUENCE meta_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_types_id_seq OWNED BY meta_types.id;

CREATE TABLE meta_versions (
    id bigint NOT NULL,
    meta_id bigint NOT NULL,
    version_no integer NOT NULL,
    code character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    note character varying(255),
    snapshot text NOT NULL,
    hash character varying(64) NOT NULL,
    created_by bigint,
    created_at timestamp(0) without time zone,
    is_auto boolean DEFAULT false NOT NULL
);

CREATE SEQUENCE meta_versions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE meta_versions_id_seq OWNED BY meta_versions.id;

CREATE TABLE meta_views (
    user_id bigint NOT NULL,
    meta_id bigint NOT NULL,
    viewed_at timestamp(0) without time zone NOT NULL,
    open_count integer DEFAULT 0 NOT NULL
);

CREATE TABLE metas (
    id bigint NOT NULL,
    code character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    label_name character varying(255),
    is_active boolean DEFAULT true NOT NULL,
    created_by bigint,
    updated_by bigint,
    ref_meta_id bigint,
    description text,
    table_name character varying(191),
    query_string text,
    json_config json,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    type_id bigint,
    widget_id bigint,
    is_open boolean DEFAULT false NOT NULL,
    load_expression_string text,
    event_expression_string text,
    before_save_expression_string text,
    after_save_expression_string text,
    var_fnc_expression_string text,
    service_url character varying(2048),
    service_headers text,
    service_query text,
    service_list_path character varying(255),
    service_total_path character varying(255),
    service_record_path character varying(255),
    service_update_method character varying(10),
    service_list_body text,
    is_log boolean DEFAULT false NOT NULL,
    is_public boolean DEFAULT false NOT NULL,
    image_path character varying(255),
    cover_path character varying(255),
    background_path character varying(255),
    path character varying(255),
    style character varying(30),
    sub_meta_type_id bigint,
    filter_layout character varying(16)
);

CREATE SEQUENCE metas_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE metas_id_seq OWNED BY metas.id;

CREATE TABLE password_reset_tokens (
    email character varying(255) NOT NULL,
    token character varying(255) NOT NULL,
    created_at timestamp(0) without time zone
);

CREATE TABLE patch_installs (
    id bigint NOT NULL,
    patch_code character varying(100),
    patch_name character varying(255) NOT NULL,
    description text,
    hash character varying(64) NOT NULL,
    source character varying(255),
    released_at timestamp(0) without time zone,
    existing character varying(10) NOT NULL,
    result json NOT NULL,
    package text NOT NULL,
    installed_by bigint,
    installed_at timestamp(0) without time zone,
    rolled_back_at timestamp(0) without time zone,
    rolled_back_by bigint
);

CREATE SEQUENCE patch_installs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE patch_installs_id_seq OWNED BY patch_installs.id;

CREATE TABLE patch_metas (
    id bigint NOT NULL,
    patch_id bigint NOT NULL,
    meta_id bigint NOT NULL
);

CREATE SEQUENCE patch_metas_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE patch_metas_id_seq OWNED BY patch_metas.id;

CREATE TABLE patches (
    id bigint NOT NULL,
    code character varying(100) NOT NULL,
    name character varying(255) NOT NULL,
    description text,
    with_used boolean DEFAULT false NOT NULL,
    status character varying(10) DEFAULT 'draft'::character varying NOT NULL,
    package text,
    hash character varying(64),
    released_at timestamp(0) without time zone,
    released_by bigint,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    data_tables json
);

CREATE SEQUENCE patches_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE patches_id_seq OWNED BY patches.id;

CREATE TABLE payment_requests (
    id bigint NOT NULL,
    integration_id bigint NOT NULL,
    meta_id bigint NOT NULL,
    record_id character varying(64) NOT NULL,
    amount numeric(18,2) NOT NULL,
    currency character varying(3) DEFAULT 'MNT'::character varying NOT NULL,
    description character varying(255),
    status character varying(16) DEFAULT 'pending'::character varying NOT NULL,
    provider character varying(32) NOT NULL,
    invoice_id character varying(128),
    qr_text text,
    qr_image text,
    pay_url character varying(255),
    app_links json,
    callback_token character varying(64) NOT NULL,
    paid_amount numeric(18,2),
    provider_payment_id character varying(128),
    paid_at timestamp(0) without time zone,
    checked_at timestamp(0) without time zone,
    error text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE payment_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE payment_requests_id_seq OWNED BY payment_requests.id;

CREATE TABLE payments (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    company_id bigint,
    kind character varying(20) NOT NULL,
    amount numeric(15,2) NOT NULL,
    lines json,
    status character varying(20) DEFAULT 'pending'::character varying NOT NULL,
    driver character varying(20) NOT NULL,
    invoice_id character varying(255),
    qr_text text,
    qr_image text,
    pay_url character varying(500),
    subject_type character varying(255),
    subject_id bigint,
    contract_step_id bigint,
    receipt_number character varying(30),
    paid_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE payments_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE payments_id_seq OWNED BY payments.id;

CREATE TABLE personal_access_tokens (
    id bigint NOT NULL,
    tokenable_type character varying(255) NOT NULL,
    tokenable_id bigint NOT NULL,
    name text NOT NULL,
    token character varying(64) NOT NULL,
    abilities text,
    last_used_at timestamp(0) without time zone,
    expires_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    customer_id bigint
);

CREATE SEQUENCE personal_access_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE personal_access_tokens_id_seq OWNED BY personal_access_tokens.id;

CREATE TABLE pm_projects (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    owner character varying(255),
    status character varying(255) DEFAULT 'active'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE pm_projects_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE pm_projects_id_seq OWNED BY pm_projects.id;

CREATE TABLE pm_tasks (
    id bigint NOT NULL,
    project_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    assignee character varying(255),
    start_date date NOT NULL,
    end_date date NOT NULL,
    progress integer DEFAULT 0 NOT NULL,
    status character varying(255) DEFAULT 'planned'::character varying NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE pm_tasks_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE pm_tasks_id_seq OWNED BY pm_tasks.id;

CREATE TABLE proc_item_categories (
    id bigint NOT NULL,
    code character varying(30) NOT NULL,
    name character varying(255) NOT NULL,
    is_service boolean DEFAULT false NOT NULL,
    is_asset boolean DEFAULT false NOT NULL,
    is_job boolean DEFAULT false NOT NULL,
    default_unit character varying(20),
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE proc_item_categories_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE proc_item_categories_id_seq OWNED BY proc_item_categories.id;

CREATE TABLE proc_items (
    id bigint NOT NULL,
    code character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    category character varying(255),
    unit character varying(255) DEFAULT 'pcs'::character varying NOT NULL,
    unit_price numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    category_id bigint,
    description text,
    is_active boolean DEFAULT true NOT NULL
);

CREATE SEQUENCE proc_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE proc_items_id_seq OWNED BY proc_items.id;

CREATE TABLE proc_order_line_deliveries (
    id bigint NOT NULL,
    order_line_id bigint NOT NULL,
    delivery_date date NOT NULL,
    quantity integer DEFAULT 1 NOT NULL,
    note character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE proc_order_line_deliveries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE proc_order_line_deliveries_id_seq OWNED BY proc_order_line_deliveries.id;

CREATE TABLE proc_purchase_order_lines (
    id bigint NOT NULL,
    purchase_order_id bigint NOT NULL,
    item_id bigint NOT NULL,
    description character varying(255),
    quantity integer DEFAULT 1 NOT NULL,
    unit_price numeric(12,2) DEFAULT '0'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    delivered_quantity integer DEFAULT 0 NOT NULL
);

CREATE SEQUENCE proc_purchase_order_lines_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE proc_purchase_order_lines_id_seq OWNED BY proc_purchase_order_lines.id;

CREATE TABLE proc_purchase_orders (
    id bigint NOT NULL,
    po_number character varying(255) NOT NULL,
    supplier_id bigint NOT NULL,
    order_date date NOT NULL,
    expected_date date,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    total_amount numeric(14,2) DEFAULT '0'::numeric NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    status_id bigint
);

CREATE SEQUENCE proc_purchase_orders_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE proc_purchase_orders_id_seq OWNED BY proc_purchase_orders.id;

CREATE TABLE proc_purchase_requests (
    id bigint NOT NULL,
    request_no character varying(255) NOT NULL,
    title character varying(255) NOT NULL,
    requested_by character varying(255),
    department character varying(255),
    item_id bigint,
    quantity integer DEFAULT 1 NOT NULL,
    needed_by date,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE proc_purchase_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE proc_purchase_requests_id_seq OWNED BY proc_purchase_requests.id;

CREATE TABLE proc_supplier_terms (
    id bigint NOT NULL,
    supplier_id bigint NOT NULL,
    payment_terms character varying(255) DEFAULT 'net_30'::character varying NOT NULL,
    currency character varying(3) DEFAULT 'MNT'::character varying NOT NULL,
    credit_limit numeric(15,2),
    tax_number character varying(255),
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE proc_supplier_terms_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE proc_supplier_terms_id_seq OWNED BY proc_supplier_terms.id;

CREATE TABLE proc_supplier_types (
    id bigint NOT NULL,
    code character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE proc_supplier_types_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE proc_supplier_types_id_seq OWNED BY proc_supplier_types.id;

CREATE TABLE proc_suppliers (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    contact_name character varying(255),
    email character varying(255),
    phone character varying(255),
    country character varying(255),
    is_active boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    supplier_type_id bigint
);

CREATE SEQUENCE proc_suppliers_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE proc_suppliers_id_seq OWNED BY proc_suppliers.id;

CREATE TABLE ratings (
    id bigint NOT NULL,
    contract_id bigint NOT NULL,
    side character varying(10) NOT NULL,
    rater_user_id bigint NOT NULL,
    rated_company_id bigint,
    rated_user_id bigint,
    stars smallint NOT NULL,
    comment text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE ratings_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE ratings_id_seq OWNED BY ratings.id;

CREATE TABLE record_log (
    id bigint NOT NULL,
    meta_id bigint,
    table_name character varying(64) NOT NULL,
    record_id bigint NOT NULL,
    action character varying(10) NOT NULL,
    changes json,
    snapshot json,
    user_id bigint,
    source character varying(20) DEFAULT 'form'::character varying NOT NULL,
    batch_id uuid,
    created_at timestamp(0) without time zone
);

CREATE SEQUENCE record_log_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE record_log_id_seq OWNED BY record_log.id;

CREATE TABLE representation_requests (
    id bigint NOT NULL,
    company_id bigint NOT NULL,
    user_id bigint NOT NULL,
    method character varying(10) NOT NULL,
    status character varying(10) DEFAULT 'pending'::character varying NOT NULL,
    token_hash character varying(64),
    expires_at timestamp(0) without time zone,
    content_id bigint,
    reason text,
    decided_by bigint,
    decided_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE representation_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE representation_requests_id_seq OWNED BY representation_requests.id;

CREATE TABLE role_log (
    id bigint NOT NULL,
    role_id bigint NOT NULL,
    action character varying(10) NOT NULL,
    changes json NOT NULL,
    user_id bigint,
    created_at timestamp(0) without time zone
);

CREATE SEQUENCE role_log_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE role_log_id_seq OWNED BY role_log.id;

CREATE TABLE roles (
    id bigint NOT NULL,
    code character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    description text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    features json
);

CREATE SEQUENCE roles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE roles_id_seq OWNED BY roles.id;

CREATE TABLE schedules (
    id bigint NOT NULL,
    code character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE schedules_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE schedules_id_seq OWNED BY schedules.id;

CREATE TABLE school_enquiries (
    id bigint NOT NULL,
    parent_name character varying(255) NOT NULL,
    email character varying(255) NOT NULL,
    phone character varying(255),
    child_name character varying(255),
    stage character varying(255) NOT NULL,
    start_year character varying(255),
    message text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE school_enquiries_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE school_enquiries_id_seq OWNED BY school_enquiries.id;

CREATE TABLE school_events (
    id bigint NOT NULL,
    title character varying(255) NOT NULL,
    starts_on date NOT NULL,
    time_text character varying(255),
    place character varying(255),
    audience character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE school_events_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE school_events_id_seq OWNED BY school_events.id;

CREATE TABLE school_visit_requests (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255) NOT NULL,
    phone character varying(255),
    visit_date date NOT NULL,
    people smallint DEFAULT '1'::smallint NOT NULL,
    message text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE school_visit_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE school_visit_requests_id_seq OWNED BY school_visit_requests.id;

CREATE TABLE session_values (
    id bigint NOT NULL,
    path character varying(100) NOT NULL,
    query text NOT NULL,
    param character varying(100),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE session_values_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE session_values_id_seq OWNED BY session_values.id;

CREATE TABLE sessions (
    id character varying(255) NOT NULL,
    user_id bigint,
    ip_address character varying(45),
    user_agent text,
    payload text NOT NULL,
    last_activity integer NOT NULL
);

CREATE TABLE sheet_syncs (
    id bigint NOT NULL,
    meta_id bigint NOT NULL,
    integration_id bigint NOT NULL,
    spreadsheet_id character varying(128) NOT NULL,
    sheet_name character varying(100) NOT NULL,
    mode character varying(16) DEFAULT 'replace'::character varying NOT NULL,
    schedule character varying(16),
    last_synced_at timestamp(0) without time zone,
    last_rows integer,
    last_error text,
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE sheet_syncs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE sheet_syncs_id_seq OWNED BY sheet_syncs.id;

CREATE TABLE site_domains (
    id bigint NOT NULL,
    site_meta_id bigint NOT NULL,
    host character varying(190) NOT NULL,
    is_primary boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE site_domains_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE site_domains_id_seq OWNED BY site_domains.id;

CREATE TABLE site_releases (
    id bigint NOT NULL,
    site_meta_id bigint NOT NULL,
    param_id bigint,
    page_meta_id bigint,
    path character varying(255),
    snapshot json,
    hash character varying(40),
    checks json,
    note text,
    restored_from_id bigint,
    publish_at timestamp(0) without time zone NOT NULL,
    published_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE site_releases_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE site_releases_id_seq OWNED BY site_releases.id;

CREATE TABLE site_visits (
    id bigint NOT NULL,
    site_meta_id bigint NOT NULL,
    path character varying(255) NOT NULL,
    day date NOT NULL,
    views integer DEFAULT 0 NOT NULL
);

CREATE SEQUENCE site_visits_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE site_visits_id_seq OWNED BY site_visits.id;

CREATE TABLE sms_messages (
    id bigint NOT NULL,
    to_number character varying(32) NOT NULL,
    body text NOT NULL,
    status character varying(16) DEFAULT 'queued'::character varying NOT NULL,
    send_before timestamp(0) without time zone,
    attempts smallint DEFAULT '0'::smallint NOT NULL,
    provider character varying(32),
    provider_id character varying(255),
    error text,
    source character varying(64),
    record_table character varying(64),
    record_id bigint,
    sent_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE sms_messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE sms_messages_id_seq OWNED BY sms_messages.id;

CREATE TABLE social_accounts (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    provider character varying(20) NOT NULL,
    provider_id character varying(191) NOT NULL,
    email character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE social_accounts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE social_accounts_id_seq OWNED BY social_accounts.id;

CREATE TABLE social_contacts (
    id bigint NOT NULL,
    integration_id bigint NOT NULL,
    platform character varying(16) NOT NULL,
    sender_id character varying(64) NOT NULL,
    name character varying(255),
    username character varying(255),
    picture text,
    chat_id bigint,
    last_incoming_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE social_contacts_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE social_contacts_id_seq OWNED BY social_contacts.id;

CREATE TABLE tags (
    id bigint NOT NULL,
    name character varying(50) NOT NULL,
    color character varying(20),
    created_by bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE tags_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE tags_id_seq OWNED BY tags.id;

CREATE TABLE tender_bidder_items (
    id bigint NOT NULL,
    tender_id bigint NOT NULL,
    bidder_id bigint NOT NULL,
    item_id bigint NOT NULL,
    unit_price numeric(14,2),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE tender_bidder_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE tender_bidder_items_id_seq OWNED BY tender_bidder_items.id;

CREATE TABLE tender_bidder_kpis (
    id bigint NOT NULL,
    tender_id bigint NOT NULL,
    bidder_id bigint NOT NULL,
    kpi_id bigint NOT NULL,
    score numeric(6,2),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE tender_bidder_kpis_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE tender_bidder_kpis_id_seq OWNED BY tender_bidder_kpis.id;

CREATE TABLE tender_bidders (
    id bigint NOT NULL,
    tender_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    contact character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE tender_bidders_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE tender_bidders_id_seq OWNED BY tender_bidders.id;

CREATE TABLE tender_items (
    id bigint NOT NULL,
    tender_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    quantity integer DEFAULT 1 NOT NULL,
    unit character varying(255) DEFAULT 'pcs'::character varying NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE tender_items_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE tender_items_id_seq OWNED BY tender_items.id;

CREATE TABLE tender_kpis (
    id bigint NOT NULL,
    tender_id bigint NOT NULL,
    name character varying(255) NOT NULL,
    weight numeric(6,2) DEFAULT '1'::numeric NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE tender_kpis_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE tender_kpis_id_seq OWNED BY tender_kpis.id;

CREATE TABLE tenders (
    id bigint NOT NULL,
    tender_no character varying(255) NOT NULL,
    title character varying(255) NOT NULL,
    budget numeric(14,2),
    deadline date,
    status character varying(255) DEFAULT 'draft'::character varying NOT NULL,
    notes text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE tenders_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE tenders_id_seq OWNED BY tenders.id;

CREATE TABLE translations (
    id bigint NOT NULL,
    meta_id bigint NOT NULL,
    table_name character varying(64) NOT NULL,
    row_id bigint NOT NULL,
    field character varying(64) NOT NULL,
    locale character varying(10) NOT NULL,
    value text NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE translations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE translations_id_seq OWNED BY translations.id;

CREATE TABLE user_integrations (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    provider character varying(32) NOT NULL,
    settings json,
    secrets text,
    last_used_at timestamp(0) without time zone,
    last_error text,
    last_error_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE user_integrations_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE user_integrations_id_seq OWNED BY user_integrations.id;

CREATE TABLE user_notifications (
    id bigint NOT NULL,
    user_id bigint NOT NULL,
    type character varying(20) DEFAULT 'info'::character varying NOT NULL,
    title character varying(255) NOT NULL,
    body text,
    link character varying(255),
    read_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    notification_meta_id bigint,
    email_status character varying(10),
    email_error character varying(255),
    emailed_at timestamp(0) without time zone
);

CREATE SEQUENCE user_notifications_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE user_notifications_id_seq OWNED BY user_notifications.id;

CREATE TABLE user_roles (
    user_id bigint NOT NULL,
    role_id bigint NOT NULL
);

CREATE TABLE users (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255) NOT NULL,
    email_verified_at timestamp(0) without time zone,
    password character varying(255) NOT NULL,
    remember_token character varying(100),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    ui_size character varying(2),
    theme_mode character varying(10),
    theme_meta_id bigint,
    locale character varying(10),
    registry_number character varying(10),
    verified_name character varying(255),
    verified_at timestamp(0) without time zone,
    preferences json,
    is_platform_owner boolean DEFAULT false NOT NULL,
    avatar character varying(80)
);

CREATE SEQUENCE users_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE users_id_seq OWNED BY users.id;

CREATE TABLE wand_demo_requests (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255) NOT NULL,
    company character varying(255),
    interest character varying(255),
    message text NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE wand_demo_requests_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE wand_demo_requests_id_seq OWNED BY wand_demo_requests.id;

CREATE TABLE web_contact_messages (
    id bigint NOT NULL,
    name character varying(255) NOT NULL,
    email character varying(255) NOT NULL,
    company character varying(255),
    message text NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE web_contact_messages_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE web_contact_messages_id_seq OWNED BY web_contact_messages.id;

CREATE TABLE wfm_status (
    id bigint NOT NULL,
    code character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    workflow_meta_id bigint,
    color character varying(255),
    meta_id bigint,
    label_name character varying(255)
);

CREATE SEQUENCE wfm_status_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE wfm_status_id_seq OWNED BY wfm_status.id;

CREATE TABLE wfm_status_log (
    id bigint NOT NULL,
    workflow_meta_id bigint NOT NULL,
    record_id bigint NOT NULL,
    status_id bigint NOT NULL,
    created_by bigint,
    created_at timestamp(0) without time zone,
    prev_status_id bigint,
    time_spent bigint
);

CREATE SEQUENCE wfm_status_log_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE wfm_status_log_id_seq OWNED BY wfm_status_log.id;

CREATE TABLE wfm_status_permissions (
    id bigint NOT NULL,
    status_id bigint NOT NULL,
    role_id bigint NOT NULL,
    can_enter boolean DEFAULT false NOT NULL,
    can_see boolean DEFAULT false NOT NULL
);

CREATE SEQUENCE wfm_status_permissions_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE wfm_status_permissions_id_seq OWNED BY wfm_status_permissions.id;

CREATE TABLE wfm_transition (
    id bigint NOT NULL,
    prev_status_id bigint,
    next_status_id bigint NOT NULL,
    criteria text,
    prev_id bigint,
    next_id bigint,
    source_id bigint,
    is_transition boolean DEFAULT true NOT NULL,
    workflow_meta_id bigint NOT NULL
);

CREATE SEQUENCE wfm_transition_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE wfm_transition_id_seq OWNED BY wfm_transition.id;

CREATE TABLE wfm_transition_roles (
    id bigint NOT NULL,
    transition_id bigint NOT NULL,
    role_id bigint NOT NULL
);

CREATE SEQUENCE wfm_transition_roles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE wfm_transition_roles_id_seq OWNED BY wfm_transition_roles.id;

CREATE TABLE widgets (
    id bigint NOT NULL,
    code character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    category character varying(255) DEFAULT 'Content'::character varying NOT NULL,
    renderer character varying(50) NOT NULL,
    icon character varying(255),
    description text,
    is_active boolean DEFAULT true NOT NULL,
    order_number integer DEFAULT 0 NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    template_meta_id bigint
);

CREATE SEQUENCE widgets_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE widgets_id_seq OWNED BY widgets.id;

ALTER TABLE ONLY api_webhooks ALTER COLUMN id SET DEFAULT nextval('api_webhooks_id_seq'::regclass);

ALTER TABLE ONLY autonumbers ALTER COLUMN id SET DEFAULT nextval('autonumbers_id_seq'::regclass);

ALTER TABLE ONLY bank_accounts ALTER COLUMN id SET DEFAULT nextval('bank_accounts_id_seq'::regclass);

ALTER TABLE ONLY bank_match_rules ALTER COLUMN id SET DEFAULT nextval('bank_match_rules_id_seq'::regclass);

ALTER TABLE ONLY bank_transactions ALTER COLUMN id SET DEFAULT nextval('bank_transactions_id_seq'::regclass);

ALTER TABLE ONLY cal_events ALTER COLUMN id SET DEFAULT nextval('cal_events_id_seq'::regclass);

ALTER TABLE ONLY cal_rooms ALTER COLUMN id SET DEFAULT nextval('cal_rooms_id_seq'::regclass);

ALTER TABLE ONLY chat_members ALTER COLUMN id SET DEFAULT nextval('chat_members_id_seq'::regclass);

ALTER TABLE ONLY chat_messages ALTER COLUMN id SET DEFAULT nextval('chat_messages_id_seq'::regclass);

ALTER TABLE ONLY chat_posts ALTER COLUMN id SET DEFAULT nextval('chat_posts_id_seq'::regclass);

ALTER TABLE ONLY chats ALTER COLUMN id SET DEFAULT nextval('chats_id_seq'::regclass);

ALTER TABLE ONLY climb_bookings ALTER COLUMN id SET DEFAULT nextval('climb_bookings_id_seq'::regclass);

ALTER TABLE ONLY climb_busy_hours ALTER COLUMN id SET DEFAULT nextval('climb_busy_hours_id_seq'::regclass);

ALTER TABLE ONLY climb_sessions ALTER COLUMN id SET DEFAULT nextval('climb_sessions_id_seq'::regclass);

ALTER TABLE ONLY cm_alerts ALTER COLUMN id SET DEFAULT nextval('cm_alerts_id_seq'::regclass);

ALTER TABLE ONLY cm_collaterals ALTER COLUMN id SET DEFAULT nextval('cm_collaterals_id_seq'::regclass);

ALTER TABLE ONLY cm_completion_act_lines ALTER COLUMN id SET DEFAULT nextval('cm_completion_act_lines_id_seq'::regclass);

ALTER TABLE ONLY cm_completion_acts ALTER COLUMN id SET DEFAULT nextval('cm_completion_acts_id_seq'::regclass);

ALTER TABLE ONLY cm_contract_lines ALTER COLUMN id SET DEFAULT nextval('cm_contract_lines_id_seq'::regclass);

ALTER TABLE ONLY cm_contract_parties ALTER COLUMN id SET DEFAULT nextval('cm_contract_parties_id_seq'::regclass);

ALTER TABLE ONLY cm_contract_penalties ALTER COLUMN id SET DEFAULT nextval('cm_contract_penalties_id_seq'::regclass);

ALTER TABLE ONLY cm_contract_terms ALTER COLUMN id SET DEFAULT nextval('cm_contract_terms_id_seq'::regclass);

ALTER TABLE ONLY cm_contract_types ALTER COLUMN id SET DEFAULT nextval('cm_contract_types_id_seq'::regclass);

ALTER TABLE ONLY cm_contracts ALTER COLUMN id SET DEFAULT nextval('cm_contracts_id_seq'::regclass);

ALTER TABLE ONLY cm_extensions ALTER COLUMN id SET DEFAULT nextval('cm_extensions_id_seq'::regclass);

ALTER TABLE ONLY cm_fines ALTER COLUMN id SET DEFAULT nextval('cm_fines_id_seq'::regclass);

ALTER TABLE ONLY cm_payment_schedules ALTER COLUMN id SET DEFAULT nextval('cm_payment_schedules_id_seq'::regclass);

ALTER TABLE ONLY cm_payments ALTER COLUMN id SET DEFAULT nextval('cm_payments_id_seq'::regclass);

ALTER TABLE ONLY cm_penalty_types ALTER COLUMN id SET DEFAULT nextval('cm_penalty_types_id_seq'::regclass);

ALTER TABLE ONLY cm_performance_reviews ALTER COLUMN id SET DEFAULT nextval('cm_performance_reviews_id_seq'::regclass);

ALTER TABLE ONLY cm_progress_reports ALTER COLUMN id SET DEFAULT nextval('cm_progress_reports_id_seq'::regclass);

ALTER TABLE ONLY cm_term_templates ALTER COLUMN id SET DEFAULT nextval('cm_term_templates_id_seq'::regclass);

ALTER TABLE ONLY cm_terminations ALTER COLUMN id SET DEFAULT nextval('cm_terminations_id_seq'::regclass);

ALTER TABLE ONLY companies ALTER COLUMN id SET DEFAULT nextval('companies_id_seq'::regclass);

ALTER TABLE ONLY company_invites ALTER COLUMN id SET DEFAULT nextval('company_invites_id_seq'::regclass);

ALTER TABLE ONLY company_members ALTER COLUMN id SET DEFAULT nextval('company_members_id_seq'::regclass);

ALTER TABLE ONLY config ALTER COLUMN id SET DEFAULT nextval('config_id_seq'::regclass);

ALTER TABLE ONLY config_user_value ALTER COLUMN id SET DEFAULT nextval('config_user_value_id_seq'::regclass);

ALTER TABLE ONLY config_value ALTER COLUMN id SET DEFAULT nextval('config_value_id_seq'::regclass);

ALTER TABLE ONLY content_map ALTER COLUMN id SET DEFAULT nextval('content_map_id_seq'::regclass);

ALTER TABLE ONLY contents ALTER COLUMN id SET DEFAULT nextval('contents_id_seq'::regclass);

ALTER TABLE ONLY contract_disputes ALTER COLUMN id SET DEFAULT nextval('contract_disputes_id_seq'::regclass);

ALTER TABLE ONLY contract_events ALTER COLUMN id SET DEFAULT nextval('contract_events_id_seq'::regclass);

ALTER TABLE ONLY contract_items ALTER COLUMN id SET DEFAULT nextval('contract_items_id_seq'::regclass);

ALTER TABLE ONLY contract_signatures ALTER COLUMN id SET DEFAULT nextval('contract_signatures_id_seq'::regclass);

ALTER TABLE ONLY contract_steps ALTER COLUMN id SET DEFAULT nextval('contract_steps_id_seq'::regclass);

ALTER TABLE ONLY contracts ALTER COLUMN id SET DEFAULT nextval('contracts_id_seq'::regclass);

ALTER TABLE ONLY crm_activities ALTER COLUMN id SET DEFAULT nextval('crm_activities_id_seq'::regclass);

ALTER TABLE ONLY crm_addresses ALTER COLUMN id SET DEFAULT nextval('crm_addresses_id_seq'::regclass);

ALTER TABLE ONLY crm_complaints ALTER COLUMN id SET DEFAULT nextval('crm_complaints_id_seq'::regclass);

ALTER TABLE ONLY crm_contacts ALTER COLUMN id SET DEFAULT nextval('crm_contacts_id_seq'::regclass);

ALTER TABLE ONLY crm_customer_categories ALTER COLUMN id SET DEFAULT nextval('crm_customer_categories_id_seq'::regclass);

ALTER TABLE ONLY crm_customer_type_dtl ALTER COLUMN id SET DEFAULT nextval('crm_customer_type_dtl_id_seq'::regclass);

ALTER TABLE ONLY crm_customer_types ALTER COLUMN id SET DEFAULT nextval('crm_customer_types_id_seq'::regclass);

ALTER TABLE ONLY crm_customers ALTER COLUMN id SET DEFAULT nextval('crm_customers_id_seq'::regclass);

ALTER TABLE ONLY crm_feedback ALTER COLUMN id SET DEFAULT nextval('crm_feedback_id_seq'::regclass);

ALTER TABLE ONLY crm_invoice_lines ALTER COLUMN id SET DEFAULT nextval('crm_invoice_lines_id_seq'::regclass);

ALTER TABLE ONLY crm_invoices ALTER COLUMN id SET DEFAULT nextval('crm_invoices_id_seq'::regclass);

ALTER TABLE ONLY crm_lead_conversions ALTER COLUMN id SET DEFAULT nextval('crm_lead_conversions_id_seq'::regclass);

ALTER TABLE ONLY crm_leads ALTER COLUMN id SET DEFAULT nextval('crm_leads_id_seq'::regclass);

ALTER TABLE ONLY crm_opportunities ALTER COLUMN id SET DEFAULT nextval('crm_opportunities_id_seq'::regclass);

ALTER TABLE ONLY crm_payments ALTER COLUMN id SET DEFAULT nextval('crm_payments_id_seq'::regclass);

ALTER TABLE ONLY crm_price_list_lines ALTER COLUMN id SET DEFAULT nextval('crm_price_list_lines_id_seq'::regclass);

ALTER TABLE ONLY crm_price_lists ALTER COLUMN id SET DEFAULT nextval('crm_price_lists_id_seq'::regclass);

ALTER TABLE ONLY crm_quotation_lines ALTER COLUMN id SET DEFAULT nextval('crm_quotation_lines_id_seq'::regclass);

ALTER TABLE ONLY crm_quotations ALTER COLUMN id SET DEFAULT nextval('crm_quotations_id_seq'::regclass);

ALTER TABLE ONLY crm_sales_order_lines ALTER COLUMN id SET DEFAULT nextval('crm_sales_order_lines_id_seq'::regclass);

ALTER TABLE ONLY crm_sales_orders ALTER COLUMN id SET DEFAULT nextval('crm_sales_orders_id_seq'::regclass);

ALTER TABLE ONLY crm_task_reminders ALTER COLUMN id SET DEFAULT nextval('crm_task_reminders_id_seq'::regclass);

ALTER TABLE ONLY crm_tasks ALTER COLUMN id SET DEFAULT nextval('crm_tasks_id_seq'::regclass);

ALTER TABLE ONLY customer_domains ALTER COLUMN id SET DEFAULT nextval('customer_domains_id_seq'::regclass);

ALTER TABLE ONLY customer_invites ALTER COLUMN id SET DEFAULT nextval('customer_invites_id_seq'::regclass);

ALTER TABLE ONLY customer_users ALTER COLUMN id SET DEFAULT nextval('customer_users_id_seq'::regclass);

ALTER TABLE ONLY customers ALTER COLUMN id SET DEFAULT nextval('customers_id_seq'::regclass);

ALTER TABLE ONLY cx_invoice_lines ALTER COLUMN id SET DEFAULT nextval('cx_invoice_lines_id_seq'::regclass);

ALTER TABLE ONLY cx_invoices ALTER COLUMN id SET DEFAULT nextval('cx_invoices_id_seq'::regclass);

ALTER TABLE ONLY cx_service_jobs ALTER COLUMN id SET DEFAULT nextval('cx_service_jobs_id_seq'::regclass);

ALTER TABLE ONLY design_imports ALTER COLUMN id SET DEFAULT nextval('design_imports_id_seq'::regclass);

ALTER TABLE ONLY eam_accounts ALTER COLUMN id SET DEFAULT nextval('eam_accounts_id_seq'::regclass);

ALTER TABLE ONLY eam_asset_transactions ALTER COLUMN id SET DEFAULT nextval('eam_asset_transactions_id_seq'::regclass);

ALTER TABLE ONLY eam_asset_transfers ALTER COLUMN id SET DEFAULT nextval('eam_asset_transfers_id_seq'::regclass);

ALTER TABLE ONLY eam_assets ALTER COLUMN id SET DEFAULT nextval('eam_assets_id_seq'::regclass);

ALTER TABLE ONLY eam_audit_lines ALTER COLUMN id SET DEFAULT nextval('eam_audit_lines_id_seq'::regclass);

ALTER TABLE ONLY eam_audits ALTER COLUMN id SET DEFAULT nextval('eam_audits_id_seq'::regclass);

ALTER TABLE ONLY eam_categories ALTER COLUMN id SET DEFAULT nextval('eam_categories_id_seq'::regclass);

ALTER TABLE ONLY eam_journal_entries ALTER COLUMN id SET DEFAULT nextval('eam_journal_entries_id_seq'::regclass);

ALTER TABLE ONLY eam_locations ALTER COLUMN id SET DEFAULT nextval('eam_locations_id_seq'::regclass);

ALTER TABLE ONLY eam_meter_readings ALTER COLUMN id SET DEFAULT nextval('eam_meter_readings_id_seq'::regclass);

ALTER TABLE ONLY eam_pm_plans ALTER COLUMN id SET DEFAULT nextval('eam_pm_plans_id_seq'::regclass);

ALTER TABLE ONLY eam_posting_rules ALTER COLUMN id SET DEFAULT nextval('eam_posting_rules_id_seq'::regclass);

ALTER TABLE ONLY eam_work_order_parts ALTER COLUMN id SET DEFAULT nextval('eam_work_order_parts_id_seq'::regclass);

ALTER TABLE ONLY eam_work_orders ALTER COLUMN id SET DEFAULT nextval('eam_work_orders_id_seq'::regclass);

ALTER TABLE ONLY ebarimt_receipts ALTER COLUMN id SET DEFAULT nextval('ebarimt_receipts_id_seq'::regclass);

ALTER TABLE ONLY escrow_entries ALTER COLUMN id SET DEFAULT nextval('escrow_entries_id_seq'::regclass);

ALTER TABLE ONLY exchange_rates ALTER COLUMN id SET DEFAULT nextval('exchange_rates_id_seq'::regclass);

ALTER TABLE ONLY failed_jobs ALTER COLUMN id SET DEFAULT nextval('failed_jobs_id_seq'::regclass);

ALTER TABLE ONLY integrations ALTER COLUMN id SET DEFAULT nextval('integrations_id_seq'::regclass);

ALTER TABLE ONLY jobs ALTER COLUMN id SET DEFAULT nextval('jobs_id_seq'::regclass);

ALTER TABLE ONLY languages ALTER COLUMN id SET DEFAULT nextval('languages_id_seq'::regclass);

ALTER TABLE ONLY lms_courses ALTER COLUMN id SET DEFAULT nextval('lms_courses_id_seq'::regclass);

ALTER TABLE ONLY lms_enrollments ALTER COLUMN id SET DEFAULT nextval('lms_enrollments_id_seq'::regclass);

ALTER TABLE ONLY lms_instructors ALTER COLUMN id SET DEFAULT nextval('lms_instructors_id_seq'::regclass);

ALTER TABLE ONLY lms_lessons ALTER COLUMN id SET DEFAULT nextval('lms_lessons_id_seq'::regclass);

ALTER TABLE ONLY lms_sessions ALTER COLUMN id SET DEFAULT nextval('lms_sessions_id_seq'::regclass);

ALTER TABLE ONLY lms_students ALTER COLUMN id SET DEFAULT nextval('lms_students_id_seq'::regclass);

ALTER TABLE ONLY market_bid_lines ALTER COLUMN id SET DEFAULT nextval('market_bid_lines_id_seq'::regclass);

ALTER TABLE ONLY market_bid_specs ALTER COLUMN id SET DEFAULT nextval('market_bid_specs_id_seq'::regclass);

ALTER TABLE ONLY market_bids ALTER COLUMN id SET DEFAULT nextval('market_bids_id_seq'::regclass);

ALTER TABLE ONLY market_categories ALTER COLUMN id SET DEFAULT nextval('market_categories_id_seq'::regclass);

ALTER TABLE ONLY market_category_follows ALTER COLUMN id SET DEFAULT nextval('market_category_follows_id_seq'::regclass);

ALTER TABLE ONLY market_category_specs ALTER COLUMN id SET DEFAULT nextval('market_category_specs_id_seq'::regclass);

ALTER TABLE ONLY market_fees ALTER COLUMN id SET DEFAULT nextval('market_fees_id_seq'::regclass);

ALTER TABLE ONLY market_tender_applications ALTER COLUMN id SET DEFAULT nextval('market_tender_applications_id_seq'::regclass);

ALTER TABLE ONLY market_tender_awards ALTER COLUMN id SET DEFAULT nextval('market_tender_awards_id_seq'::regclass);

ALTER TABLE ONLY market_tender_events ALTER COLUMN id SET DEFAULT nextval('market_tender_events_id_seq'::regclass);

ALTER TABLE ONLY market_tender_files ALTER COLUMN id SET DEFAULT nextval('market_tender_files_id_seq'::regclass);

ALTER TABLE ONLY market_tender_items ALTER COLUMN id SET DEFAULT nextval('market_tender_items_id_seq'::regclass);

ALTER TABLE ONLY market_tender_messages ALTER COLUMN id SET DEFAULT nextval('market_tender_messages_id_seq'::regclass);

ALTER TABLE ONLY market_tender_specs ALTER COLUMN id SET DEFAULT nextval('market_tender_specs_id_seq'::regclass);

ALTER TABLE ONLY market_tenders ALTER COLUMN id SET DEFAULT nextval('market_tenders_id_seq'::regclass);

ALTER TABLE ONLY meta_actions ALTER COLUMN id SET DEFAULT nextval('meta_actions_id_seq'::regclass);

ALTER TABLE ONLY meta_apps ALTER COLUMN id SET DEFAULT nextval('meta_apps_id_seq'::regclass);

ALTER TABLE ONLY meta_calendars ALTER COLUMN id SET DEFAULT nextval('meta_calendars_id_seq'::regclass);

ALTER TABLE ONLY meta_datagrids ALTER COLUMN id SET DEFAULT nextval('meta_datagrids_id_seq'::regclass);

ALTER TABLE ONLY meta_forms ALTER COLUMN id SET DEFAULT nextval('meta_forms_id_seq'::regclass);

ALTER TABLE ONLY meta_meta_map ALTER COLUMN id SET DEFAULT nextval('meta_meta_map_id_seq'::regclass);

ALTER TABLE ONLY meta_notification_map ALTER COLUMN id SET DEFAULT nextval('meta_notification_map_id_seq'::regclass);

ALTER TABLE ONLY meta_param_map ALTER COLUMN id SET DEFAULT nextval('meta_param_map_id_seq'::regclass);

ALTER TABLE ONLY meta_params ALTER COLUMN id SET DEFAULT nextval('meta_params_id_seq'::regclass);

ALTER TABLE ONLY meta_permissions ALTER COLUMN id SET DEFAULT nextval('meta_permissions_id_seq'::regclass);

ALTER TABLE ONLY meta_process_behaviour ALTER COLUMN id SET DEFAULT nextval('meta_process_behaviour_id_seq'::regclass);

ALTER TABLE ONLY meta_process_transition ALTER COLUMN id SET DEFAULT nextval('meta_process_transition_id_seq'::regclass);

ALTER TABLE ONLY meta_process_workflow ALTER COLUMN id SET DEFAULT nextval('meta_process_workflow_id_seq'::regclass);

ALTER TABLE ONLY meta_schedules ALTER COLUMN id SET DEFAULT nextval('meta_schedules_id_seq'::regclass);

ALTER TABLE ONLY meta_shares ALTER COLUMN id SET DEFAULT nextval('meta_shares_id_seq'::regclass);

ALTER TABLE ONLY meta_structures ALTER COLUMN id SET DEFAULT nextval('meta_structures_id_seq'::regclass);

ALTER TABLE ONLY meta_styles ALTER COLUMN id SET DEFAULT nextval('meta_styles_id_seq'::regclass);

ALTER TABLE ONLY meta_tag_map ALTER COLUMN id SET DEFAULT nextval('meta_tag_map_id_seq'::regclass);

ALTER TABLE ONLY meta_types ALTER COLUMN id SET DEFAULT nextval('meta_types_id_seq'::regclass);

ALTER TABLE ONLY meta_versions ALTER COLUMN id SET DEFAULT nextval('meta_versions_id_seq'::regclass);

ALTER TABLE ONLY metas ALTER COLUMN id SET DEFAULT nextval('metas_id_seq'::regclass);

ALTER TABLE ONLY patch_installs ALTER COLUMN id SET DEFAULT nextval('patch_installs_id_seq'::regclass);

ALTER TABLE ONLY patch_metas ALTER COLUMN id SET DEFAULT nextval('patch_metas_id_seq'::regclass);

ALTER TABLE ONLY patches ALTER COLUMN id SET DEFAULT nextval('patches_id_seq'::regclass);

ALTER TABLE ONLY payment_requests ALTER COLUMN id SET DEFAULT nextval('payment_requests_id_seq'::regclass);

ALTER TABLE ONLY payments ALTER COLUMN id SET DEFAULT nextval('payments_id_seq'::regclass);

ALTER TABLE ONLY personal_access_tokens ALTER COLUMN id SET DEFAULT nextval('personal_access_tokens_id_seq'::regclass);

ALTER TABLE ONLY pm_projects ALTER COLUMN id SET DEFAULT nextval('pm_projects_id_seq'::regclass);

ALTER TABLE ONLY pm_tasks ALTER COLUMN id SET DEFAULT nextval('pm_tasks_id_seq'::regclass);

ALTER TABLE ONLY proc_item_categories ALTER COLUMN id SET DEFAULT nextval('proc_item_categories_id_seq'::regclass);

ALTER TABLE ONLY proc_items ALTER COLUMN id SET DEFAULT nextval('proc_items_id_seq'::regclass);

ALTER TABLE ONLY proc_order_line_deliveries ALTER COLUMN id SET DEFAULT nextval('proc_order_line_deliveries_id_seq'::regclass);

ALTER TABLE ONLY proc_purchase_order_lines ALTER COLUMN id SET DEFAULT nextval('proc_purchase_order_lines_id_seq'::regclass);

ALTER TABLE ONLY proc_purchase_orders ALTER COLUMN id SET DEFAULT nextval('proc_purchase_orders_id_seq'::regclass);

ALTER TABLE ONLY proc_purchase_requests ALTER COLUMN id SET DEFAULT nextval('proc_purchase_requests_id_seq'::regclass);

ALTER TABLE ONLY proc_supplier_terms ALTER COLUMN id SET DEFAULT nextval('proc_supplier_terms_id_seq'::regclass);

ALTER TABLE ONLY proc_supplier_types ALTER COLUMN id SET DEFAULT nextval('proc_supplier_types_id_seq'::regclass);

ALTER TABLE ONLY proc_suppliers ALTER COLUMN id SET DEFAULT nextval('proc_suppliers_id_seq'::regclass);

ALTER TABLE ONLY ratings ALTER COLUMN id SET DEFAULT nextval('ratings_id_seq'::regclass);

ALTER TABLE ONLY record_log ALTER COLUMN id SET DEFAULT nextval('record_log_id_seq'::regclass);

ALTER TABLE ONLY representation_requests ALTER COLUMN id SET DEFAULT nextval('representation_requests_id_seq'::regclass);

ALTER TABLE ONLY role_log ALTER COLUMN id SET DEFAULT nextval('role_log_id_seq'::regclass);

ALTER TABLE ONLY roles ALTER COLUMN id SET DEFAULT nextval('roles_id_seq'::regclass);

ALTER TABLE ONLY schedules ALTER COLUMN id SET DEFAULT nextval('schedules_id_seq'::regclass);

ALTER TABLE ONLY school_enquiries ALTER COLUMN id SET DEFAULT nextval('school_enquiries_id_seq'::regclass);

ALTER TABLE ONLY school_events ALTER COLUMN id SET DEFAULT nextval('school_events_id_seq'::regclass);

ALTER TABLE ONLY school_visit_requests ALTER COLUMN id SET DEFAULT nextval('school_visit_requests_id_seq'::regclass);

ALTER TABLE ONLY session_values ALTER COLUMN id SET DEFAULT nextval('session_values_id_seq'::regclass);

ALTER TABLE ONLY sheet_syncs ALTER COLUMN id SET DEFAULT nextval('sheet_syncs_id_seq'::regclass);

ALTER TABLE ONLY site_domains ALTER COLUMN id SET DEFAULT nextval('site_domains_id_seq'::regclass);

ALTER TABLE ONLY site_releases ALTER COLUMN id SET DEFAULT nextval('site_releases_id_seq'::regclass);

ALTER TABLE ONLY site_visits ALTER COLUMN id SET DEFAULT nextval('site_visits_id_seq'::regclass);

ALTER TABLE ONLY sms_messages ALTER COLUMN id SET DEFAULT nextval('sms_messages_id_seq'::regclass);

ALTER TABLE ONLY social_accounts ALTER COLUMN id SET DEFAULT nextval('social_accounts_id_seq'::regclass);

ALTER TABLE ONLY social_contacts ALTER COLUMN id SET DEFAULT nextval('social_contacts_id_seq'::regclass);

ALTER TABLE ONLY tags ALTER COLUMN id SET DEFAULT nextval('tags_id_seq'::regclass);

ALTER TABLE ONLY tender_bidder_items ALTER COLUMN id SET DEFAULT nextval('tender_bidder_items_id_seq'::regclass);

ALTER TABLE ONLY tender_bidder_kpis ALTER COLUMN id SET DEFAULT nextval('tender_bidder_kpis_id_seq'::regclass);

ALTER TABLE ONLY tender_bidders ALTER COLUMN id SET DEFAULT nextval('tender_bidders_id_seq'::regclass);

ALTER TABLE ONLY tender_items ALTER COLUMN id SET DEFAULT nextval('tender_items_id_seq'::regclass);

ALTER TABLE ONLY tender_kpis ALTER COLUMN id SET DEFAULT nextval('tender_kpis_id_seq'::regclass);

ALTER TABLE ONLY tenders ALTER COLUMN id SET DEFAULT nextval('tenders_id_seq'::regclass);

ALTER TABLE ONLY translations ALTER COLUMN id SET DEFAULT nextval('translations_id_seq'::regclass);

ALTER TABLE ONLY user_integrations ALTER COLUMN id SET DEFAULT nextval('user_integrations_id_seq'::regclass);

ALTER TABLE ONLY user_notifications ALTER COLUMN id SET DEFAULT nextval('user_notifications_id_seq'::regclass);

ALTER TABLE ONLY users ALTER COLUMN id SET DEFAULT nextval('users_id_seq'::regclass);

ALTER TABLE ONLY wand_demo_requests ALTER COLUMN id SET DEFAULT nextval('wand_demo_requests_id_seq'::regclass);

ALTER TABLE ONLY web_contact_messages ALTER COLUMN id SET DEFAULT nextval('web_contact_messages_id_seq'::regclass);

ALTER TABLE ONLY wfm_status ALTER COLUMN id SET DEFAULT nextval('wfm_status_id_seq'::regclass);

ALTER TABLE ONLY wfm_status_log ALTER COLUMN id SET DEFAULT nextval('wfm_status_log_id_seq'::regclass);

ALTER TABLE ONLY wfm_status_permissions ALTER COLUMN id SET DEFAULT nextval('wfm_status_permissions_id_seq'::regclass);

ALTER TABLE ONLY wfm_transition ALTER COLUMN id SET DEFAULT nextval('wfm_transition_id_seq'::regclass);

ALTER TABLE ONLY wfm_transition_roles ALTER COLUMN id SET DEFAULT nextval('wfm_transition_roles_id_seq'::regclass);

ALTER TABLE ONLY widgets ALTER COLUMN id SET DEFAULT nextval('widgets_id_seq'::regclass);

