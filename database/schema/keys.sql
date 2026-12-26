
ALTER TABLE ONLY api_webhooks
    ADD CONSTRAINT api_webhooks_pkey PRIMARY KEY (id);

ALTER TABLE ONLY autonumbers
    ADD CONSTRAINT autonumbers_pkey PRIMARY KEY (id);

ALTER TABLE ONLY autonumbers
    ADD CONSTRAINT autonumbers_table_name_column_name_prefix_suffix_unique UNIQUE (table_name, column_name, prefix, suffix);

ALTER TABLE ONLY bank_accounts
    ADD CONSTRAINT bank_accounts_integration_id_account_number_unique UNIQUE (integration_id, account_number);

ALTER TABLE ONLY bank_accounts
    ADD CONSTRAINT bank_accounts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY bank_match_rules
    ADD CONSTRAINT bank_match_rules_pkey PRIMARY KEY (id);

ALTER TABLE ONLY bank_transactions
    ADD CONSTRAINT bank_transactions_bank_account_id_bank_ref_unique UNIQUE (bank_account_id, bank_ref);

ALTER TABLE ONLY bank_transactions
    ADD CONSTRAINT bank_transactions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cache_locks
    ADD CONSTRAINT cache_locks_pkey PRIMARY KEY (key);

ALTER TABLE ONLY cache
    ADD CONSTRAINT cache_pkey PRIMARY KEY (key);

ALTER TABLE ONLY cal_events
    ADD CONSTRAINT cal_events_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cal_rooms
    ADD CONSTRAINT cal_rooms_pkey PRIMARY KEY (id);

ALTER TABLE ONLY chat_members
    ADD CONSTRAINT chat_members_chat_id_user_id_unique UNIQUE (chat_id, user_id);

ALTER TABLE ONLY chat_members
    ADD CONSTRAINT chat_members_pkey PRIMARY KEY (id);

ALTER TABLE ONLY chat_messages
    ADD CONSTRAINT chat_messages_pkey PRIMARY KEY (id);

ALTER TABLE ONLY chat_posts
    ADD CONSTRAINT chat_posts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY chats
    ADD CONSTRAINT chats_direct_key_unique UNIQUE (direct_key);

ALTER TABLE ONLY chats
    ADD CONSTRAINT chats_pkey PRIMARY KEY (id);

ALTER TABLE ONLY climb_bookings
    ADD CONSTRAINT climb_bookings_pkey PRIMARY KEY (id);

ALTER TABLE ONLY climb_busy_hours
    ADD CONSTRAINT climb_busy_hours_pkey PRIMARY KEY (id);

ALTER TABLE ONLY climb_sessions
    ADD CONSTRAINT climb_sessions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_alerts
    ADD CONSTRAINT cm_alerts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_alerts
    ADD CONSTRAINT cm_alerts_ref_key_alerted_on_unique UNIQUE (ref_key, alerted_on);

ALTER TABLE ONLY cm_collaterals
    ADD CONSTRAINT cm_collaterals_collateral_no_unique UNIQUE (collateral_no);

ALTER TABLE ONLY cm_collaterals
    ADD CONSTRAINT cm_collaterals_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_completion_act_lines
    ADD CONSTRAINT cm_completion_act_lines_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_completion_acts
    ADD CONSTRAINT cm_completion_acts_act_no_unique UNIQUE (act_no);

ALTER TABLE ONLY cm_completion_acts
    ADD CONSTRAINT cm_completion_acts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_contract_lines
    ADD CONSTRAINT cm_contract_lines_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_contract_parties
    ADD CONSTRAINT cm_contract_parties_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_contract_penalties
    ADD CONSTRAINT cm_contract_penalties_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_contract_terms
    ADD CONSTRAINT cm_contract_terms_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_contract_types
    ADD CONSTRAINT cm_contract_types_code_unique UNIQUE (code);

ALTER TABLE ONLY cm_contract_types
    ADD CONSTRAINT cm_contract_types_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_contracts
    ADD CONSTRAINT cm_contracts_contract_no_unique UNIQUE (contract_no);

ALTER TABLE ONLY cm_contracts
    ADD CONSTRAINT cm_contracts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_extensions
    ADD CONSTRAINT cm_extensions_ext_no_unique UNIQUE (ext_no);

ALTER TABLE ONLY cm_extensions
    ADD CONSTRAINT cm_extensions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_fines
    ADD CONSTRAINT cm_fines_fine_no_unique UNIQUE (fine_no);

ALTER TABLE ONLY cm_fines
    ADD CONSTRAINT cm_fines_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_payment_schedules
    ADD CONSTRAINT cm_payment_schedules_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_payments
    ADD CONSTRAINT cm_payments_payment_no_unique UNIQUE (payment_no);

ALTER TABLE ONLY cm_payments
    ADD CONSTRAINT cm_payments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_penalty_types
    ADD CONSTRAINT cm_penalty_types_code_unique UNIQUE (code);

ALTER TABLE ONLY cm_penalty_types
    ADD CONSTRAINT cm_penalty_types_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_performance_reviews
    ADD CONSTRAINT cm_performance_reviews_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_progress_reports
    ADD CONSTRAINT cm_progress_reports_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_term_templates
    ADD CONSTRAINT cm_term_templates_code_unique UNIQUE (code);

ALTER TABLE ONLY cm_term_templates
    ADD CONSTRAINT cm_term_templates_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_terminations
    ADD CONSTRAINT cm_terminations_contract_id_unique UNIQUE (contract_id);

ALTER TABLE ONLY cm_terminations
    ADD CONSTRAINT cm_terminations_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cm_terminations
    ADD CONSTRAINT cm_terminations_termination_no_unique UNIQUE (termination_no);

ALTER TABLE ONLY companies
    ADD CONSTRAINT companies_pkey PRIMARY KEY (id);

ALTER TABLE ONLY companies
    ADD CONSTRAINT companies_registry_number_unique UNIQUE (registry_number);

ALTER TABLE ONLY company_invites
    ADD CONSTRAINT company_invites_pkey PRIMARY KEY (id);

ALTER TABLE ONLY company_invites
    ADD CONSTRAINT company_invites_token_hash_unique UNIQUE (token_hash);

ALTER TABLE ONLY company_members
    ADD CONSTRAINT company_members_company_id_user_id_unique UNIQUE (company_id, user_id);

ALTER TABLE ONLY company_members
    ADD CONSTRAINT company_members_pkey PRIMARY KEY (id);

ALTER TABLE ONLY config
    ADD CONSTRAINT config_code_unique UNIQUE (code);

ALTER TABLE ONLY config
    ADD CONSTRAINT config_pkey PRIMARY KEY (id);

ALTER TABLE ONLY config_user_value
    ADD CONSTRAINT config_user_value_pkey PRIMARY KEY (id);

ALTER TABLE ONLY config_value
    ADD CONSTRAINT config_value_pkey PRIMARY KEY (id);

ALTER TABLE ONLY content_map
    ADD CONSTRAINT content_map_content_id_record_id_param_id_unique UNIQUE (content_id, record_id, param_id);

ALTER TABLE ONLY content_map
    ADD CONSTRAINT content_map_pkey PRIMARY KEY (id);

ALTER TABLE ONLY contents
    ADD CONSTRAINT contents_pkey PRIMARY KEY (id);

ALTER TABLE ONLY contract_disputes
    ADD CONSTRAINT contract_disputes_pkey PRIMARY KEY (id);

ALTER TABLE ONLY contract_events
    ADD CONSTRAINT contract_events_pkey PRIMARY KEY (id);

ALTER TABLE ONLY contract_items
    ADD CONSTRAINT contract_items_pkey PRIMARY KEY (id);

ALTER TABLE ONLY contract_signatures
    ADD CONSTRAINT contract_signatures_contract_id_side_unique UNIQUE (contract_id, side);

ALTER TABLE ONLY contract_signatures
    ADD CONSTRAINT contract_signatures_pkey PRIMARY KEY (id);

ALTER TABLE ONLY contract_steps
    ADD CONSTRAINT contract_steps_pkey PRIMARY KEY (id);

ALTER TABLE ONLY contracts
    ADD CONSTRAINT contracts_number_unique UNIQUE (number);

ALTER TABLE ONLY contracts
    ADD CONSTRAINT contracts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_activities
    ADD CONSTRAINT crm_activities_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_addresses
    ADD CONSTRAINT crm_addresses_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_complaints
    ADD CONSTRAINT crm_complaints_complaint_no_unique UNIQUE (complaint_no);

ALTER TABLE ONLY crm_complaints
    ADD CONSTRAINT crm_complaints_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_contacts
    ADD CONSTRAINT crm_contacts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_customer_categories
    ADD CONSTRAINT crm_customer_categories_code_unique UNIQUE (code);

ALTER TABLE ONLY crm_customer_categories
    ADD CONSTRAINT crm_customer_categories_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_customer_type_dtl
    ADD CONSTRAINT crm_customer_type_dtl_customer_id_customer_type_id_unique UNIQUE (customer_id, customer_type_id);

ALTER TABLE ONLY crm_customer_type_dtl
    ADD CONSTRAINT crm_customer_type_dtl_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_customer_types
    ADD CONSTRAINT crm_customer_types_code_unique UNIQUE (code);

ALTER TABLE ONLY crm_customer_types
    ADD CONSTRAINT crm_customer_types_name_unique UNIQUE (name);

ALTER TABLE ONLY crm_customer_types
    ADD CONSTRAINT crm_customer_types_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_customers
    ADD CONSTRAINT crm_customers_code_unique UNIQUE (code);

ALTER TABLE ONLY crm_customers
    ADD CONSTRAINT crm_customers_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_feedback
    ADD CONSTRAINT crm_feedback_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_invoice_lines
    ADD CONSTRAINT crm_invoice_lines_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_invoices
    ADD CONSTRAINT crm_invoices_invoice_no_unique UNIQUE (invoice_no);

ALTER TABLE ONLY crm_invoices
    ADD CONSTRAINT crm_invoices_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_invoices
    ADD CONSTRAINT crm_invoices_sales_order_id_unique UNIQUE (sales_order_id);

ALTER TABLE ONLY crm_lead_conversions
    ADD CONSTRAINT crm_lead_conversions_lead_id_unique UNIQUE (lead_id);

ALTER TABLE ONLY crm_lead_conversions
    ADD CONSTRAINT crm_lead_conversions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_leads
    ADD CONSTRAINT crm_leads_lead_no_unique UNIQUE (lead_no);

ALTER TABLE ONLY crm_leads
    ADD CONSTRAINT crm_leads_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_opportunities
    ADD CONSTRAINT crm_opportunities_opp_no_unique UNIQUE (opp_no);

ALTER TABLE ONLY crm_opportunities
    ADD CONSTRAINT crm_opportunities_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_payments
    ADD CONSTRAINT crm_payments_payment_no_unique UNIQUE (payment_no);

ALTER TABLE ONLY crm_payments
    ADD CONSTRAINT crm_payments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_price_list_lines
    ADD CONSTRAINT crm_price_list_lines_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_price_lists
    ADD CONSTRAINT crm_price_lists_code_unique UNIQUE (code);

ALTER TABLE ONLY crm_price_lists
    ADD CONSTRAINT crm_price_lists_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_quotation_lines
    ADD CONSTRAINT crm_quotation_lines_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_quotations
    ADD CONSTRAINT crm_quotations_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_quotations
    ADD CONSTRAINT crm_quotations_quote_no_unique UNIQUE (quote_no);

ALTER TABLE ONLY crm_sales_order_lines
    ADD CONSTRAINT crm_sales_order_lines_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_sales_orders
    ADD CONSTRAINT crm_sales_orders_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_sales_orders
    ADD CONSTRAINT crm_sales_orders_quotation_id_unique UNIQUE (quotation_id);

ALTER TABLE ONLY crm_sales_orders
    ADD CONSTRAINT crm_sales_orders_so_number_unique UNIQUE (so_number);

ALTER TABLE ONLY crm_task_reminders
    ADD CONSTRAINT crm_task_reminders_pkey PRIMARY KEY (id);

ALTER TABLE ONLY crm_task_reminders
    ADD CONSTRAINT crm_task_reminders_task_id_reminded_on_unique UNIQUE (task_id, reminded_on);

ALTER TABLE ONLY crm_tasks
    ADD CONSTRAINT crm_tasks_pkey PRIMARY KEY (id);

ALTER TABLE ONLY customer_domains
    ADD CONSTRAINT customer_domains_domain_unique UNIQUE (domain);

ALTER TABLE ONLY customer_domains
    ADD CONSTRAINT customer_domains_pkey PRIMARY KEY (id);

ALTER TABLE ONLY customer_invites
    ADD CONSTRAINT customer_invites_code_unique UNIQUE (code);

ALTER TABLE ONLY customer_invites
    ADD CONSTRAINT customer_invites_pkey PRIMARY KEY (id);

ALTER TABLE ONLY customer_users
    ADD CONSTRAINT customer_users_customer_id_user_id_unique UNIQUE (customer_id, user_id);

ALTER TABLE ONLY customer_users
    ADD CONSTRAINT customer_users_pkey PRIMARY KEY (id);

ALTER TABLE ONLY customers
    ADD CONSTRAINT customers_code_unique UNIQUE (code);

ALTER TABLE ONLY customers
    ADD CONSTRAINT customers_pkey PRIMARY KEY (id);

ALTER TABLE ONLY customers
    ADD CONSTRAINT customers_schema_name_unique UNIQUE (schema_name);

ALTER TABLE ONLY cx_invoice_lines
    ADD CONSTRAINT cx_invoice_lines_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cx_invoices
    ADD CONSTRAINT cx_invoices_invoice_no_unique UNIQUE (invoice_no);

ALTER TABLE ONLY cx_invoices
    ADD CONSTRAINT cx_invoices_pkey PRIMARY KEY (id);

ALTER TABLE ONLY cx_service_jobs
    ADD CONSTRAINT cx_service_jobs_job_no_unique UNIQUE (job_no);

ALTER TABLE ONLY cx_service_jobs
    ADD CONSTRAINT cx_service_jobs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY design_imports
    ADD CONSTRAINT design_imports_pkey PRIMARY KEY (id);

ALTER TABLE ONLY design_imports
    ADD CONSTRAINT design_imports_uid_unique UNIQUE (uid);

ALTER TABLE ONLY eam_accounts
    ADD CONSTRAINT eam_accounts_code_unique UNIQUE (code);

ALTER TABLE ONLY eam_accounts
    ADD CONSTRAINT eam_accounts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY eam_asset_transactions
    ADD CONSTRAINT eam_asset_transactions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY eam_asset_transactions
    ADD CONSTRAINT eam_asset_transactions_txn_no_unique UNIQUE (txn_no);

ALTER TABLE ONLY eam_asset_transfers
    ADD CONSTRAINT eam_asset_transfers_pkey PRIMARY KEY (id);

ALTER TABLE ONLY eam_assets
    ADD CONSTRAINT eam_assets_asset_tag_unique UNIQUE (asset_tag);

ALTER TABLE ONLY eam_assets
    ADD CONSTRAINT eam_assets_pkey PRIMARY KEY (id);

ALTER TABLE ONLY eam_audit_lines
    ADD CONSTRAINT eam_audit_lines_pkey PRIMARY KEY (id);

ALTER TABLE ONLY eam_audits
    ADD CONSTRAINT eam_audits_audit_no_unique UNIQUE (audit_no);

ALTER TABLE ONLY eam_audits
    ADD CONSTRAINT eam_audits_pkey PRIMARY KEY (id);

ALTER TABLE ONLY eam_categories
    ADD CONSTRAINT eam_categories_pkey PRIMARY KEY (id);

ALTER TABLE ONLY eam_journal_entries
    ADD CONSTRAINT eam_journal_entries_pkey PRIMARY KEY (id);

ALTER TABLE ONLY eam_locations
    ADD CONSTRAINT eam_locations_code_unique UNIQUE (code);

ALTER TABLE ONLY eam_locations
    ADD CONSTRAINT eam_locations_pkey PRIMARY KEY (id);

ALTER TABLE ONLY eam_meter_readings
    ADD CONSTRAINT eam_meter_readings_pkey PRIMARY KEY (id);

ALTER TABLE ONLY eam_pm_plans
    ADD CONSTRAINT eam_pm_plans_pkey PRIMARY KEY (id);

ALTER TABLE ONLY eam_posting_rules
    ADD CONSTRAINT eam_posting_rules_pkey PRIMARY KEY (id);

ALTER TABLE ONLY eam_posting_rules
    ADD CONSTRAINT eam_posting_rules_txn_type_part_unique UNIQUE (txn_type, part);

ALTER TABLE ONLY eam_work_order_parts
    ADD CONSTRAINT eam_work_order_parts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY eam_work_orders
    ADD CONSTRAINT eam_work_orders_pkey PRIMARY KEY (id);

ALTER TABLE ONLY eam_work_orders
    ADD CONSTRAINT eam_work_orders_wo_no_unique UNIQUE (wo_no);

ALTER TABLE ONLY ebarimt_receipts
    ADD CONSTRAINT ebarimt_receipts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY ebarimt_receipts
    ADD CONSTRAINT ebarimt_receipts_receipt_id_unique UNIQUE (receipt_id);

ALTER TABLE ONLY escrow_entries
    ADD CONSTRAINT escrow_entries_pkey PRIMARY KEY (id);

ALTER TABLE ONLY exchange_rates
    ADD CONSTRAINT exchange_rates_pkey PRIMARY KEY (id);

ALTER TABLE ONLY exchange_rates
    ADD CONSTRAINT exchange_rates_rate_date_currency_source_unique UNIQUE (rate_date, currency, source);

ALTER TABLE ONLY failed_jobs
    ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY failed_jobs
    ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);

ALTER TABLE ONLY integrations
    ADD CONSTRAINT integrations_pkey PRIMARY KEY (id);

ALTER TABLE ONLY job_batches
    ADD CONSTRAINT job_batches_pkey PRIMARY KEY (id);

ALTER TABLE ONLY jobs
    ADD CONSTRAINT jobs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY languages
    ADD CONSTRAINT languages_code_unique UNIQUE (code);

ALTER TABLE ONLY languages
    ADD CONSTRAINT languages_pkey PRIMARY KEY (id);

ALTER TABLE ONLY lms_courses
    ADD CONSTRAINT lms_courses_code_unique UNIQUE (code);

ALTER TABLE ONLY lms_courses
    ADD CONSTRAINT lms_courses_pkey PRIMARY KEY (id);

ALTER TABLE ONLY lms_enrollments
    ADD CONSTRAINT lms_enrollments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY lms_instructors
    ADD CONSTRAINT lms_instructors_pkey PRIMARY KEY (id);

ALTER TABLE ONLY lms_lessons
    ADD CONSTRAINT lms_lessons_pkey PRIMARY KEY (id);

ALTER TABLE ONLY lms_sessions
    ADD CONSTRAINT lms_sessions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY lms_students
    ADD CONSTRAINT lms_students_pkey PRIMARY KEY (id);

ALTER TABLE ONLY market_bid_lines
    ADD CONSTRAINT market_bid_lines_pkey PRIMARY KEY (id);

ALTER TABLE ONLY market_bid_specs
    ADD CONSTRAINT market_bid_specs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY market_bids
    ADD CONSTRAINT market_bids_pkey PRIMARY KEY (id);

ALTER TABLE ONLY market_categories
    ADD CONSTRAINT market_categories_pkey PRIMARY KEY (id);

ALTER TABLE ONLY market_category_follows
    ADD CONSTRAINT market_category_follows_pkey PRIMARY KEY (id);

ALTER TABLE ONLY market_category_follows
    ADD CONSTRAINT market_category_follows_user_id_category_id_unique UNIQUE (user_id, category_id);

ALTER TABLE ONLY market_category_specs
    ADD CONSTRAINT market_category_specs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY market_fees
    ADD CONSTRAINT market_fees_kind_unique UNIQUE (kind);

ALTER TABLE ONLY market_fees
    ADD CONSTRAINT market_fees_pkey PRIMARY KEY (id);

ALTER TABLE ONLY market_tender_applications
    ADD CONSTRAINT market_tender_applications_pkey PRIMARY KEY (id);

ALTER TABLE ONLY market_tender_awards
    ADD CONSTRAINT market_tender_awards_pkey PRIMARY KEY (id);

ALTER TABLE ONLY market_tender_events
    ADD CONSTRAINT market_tender_events_pkey PRIMARY KEY (id);

ALTER TABLE ONLY market_tender_files
    ADD CONSTRAINT market_tender_files_pkey PRIMARY KEY (id);

ALTER TABLE ONLY market_tender_items
    ADD CONSTRAINT market_tender_items_pkey PRIMARY KEY (id);

ALTER TABLE ONLY market_tender_messages
    ADD CONSTRAINT market_tender_messages_pkey PRIMARY KEY (id);

ALTER TABLE ONLY market_tender_specs
    ADD CONSTRAINT market_tender_specs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY market_tenders
    ADD CONSTRAINT market_tenders_code_unique UNIQUE (code);

ALTER TABLE ONLY market_tenders
    ADD CONSTRAINT market_tenders_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_actions
    ADD CONSTRAINT meta_actions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_apps
    ADD CONSTRAINT meta_apps_meta_id_unique UNIQUE (meta_id);

ALTER TABLE ONLY meta_apps
    ADD CONSTRAINT meta_apps_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_calendars
    ADD CONSTRAINT meta_calendars_meta_id_unique UNIQUE (meta_id);

ALTER TABLE ONLY meta_calendars
    ADD CONSTRAINT meta_calendars_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_datagrids
    ADD CONSTRAINT meta_datagrids_meta_id_unique UNIQUE (meta_id);

ALTER TABLE ONLY meta_datagrids
    ADD CONSTRAINT meta_datagrids_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_forms
    ADD CONSTRAINT meta_forms_meta_id_unique UNIQUE (meta_id);

ALTER TABLE ONLY meta_forms
    ADD CONSTRAINT meta_forms_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_meta_map
    ADD CONSTRAINT meta_meta_map_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_notification_map
    ADD CONSTRAINT meta_notification_map_notification_id_unique UNIQUE (notification_id);

ALTER TABLE ONLY meta_notification_map
    ADD CONSTRAINT meta_notification_map_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_param_map
    ADD CONSTRAINT meta_param_map_meta_map_id_trg_param_id_unique UNIQUE (meta_map_id, trg_param_id);

ALTER TABLE ONLY meta_param_map
    ADD CONSTRAINT meta_param_map_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_params
    ADD CONSTRAINT meta_params_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_permissions
    ADD CONSTRAINT meta_permissions_meta_id_role_id_unique UNIQUE (meta_id, role_id);

ALTER TABLE ONLY meta_permissions
    ADD CONSTRAINT meta_permissions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_process_behaviour
    ADD CONSTRAINT meta_process_behaviour_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_process_transition
    ADD CONSTRAINT meta_process_transition_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_process_workflow
    ADD CONSTRAINT meta_process_workflow_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_schedules
    ADD CONSTRAINT meta_schedules_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_shares
    ADD CONSTRAINT meta_shares_meta_id_user_id_unique UNIQUE (meta_id, user_id);

ALTER TABLE ONLY meta_shares
    ADD CONSTRAINT meta_shares_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_stars
    ADD CONSTRAINT meta_stars_pkey PRIMARY KEY (user_id, meta_id);

ALTER TABLE ONLY meta_structures
    ADD CONSTRAINT meta_structures_meta_id_unique UNIQUE (meta_id);

ALTER TABLE ONLY meta_structures
    ADD CONSTRAINT meta_structures_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_structures
    ADD CONSTRAINT meta_structures_table_name_unique UNIQUE (table_name);

ALTER TABLE ONLY meta_styles
    ADD CONSTRAINT meta_styles_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_tag_map
    ADD CONSTRAINT meta_tag_map_meta_id_tag_id_unique UNIQUE (meta_id, tag_id);

ALTER TABLE ONLY meta_tag_map
    ADD CONSTRAINT meta_tag_map_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_types
    ADD CONSTRAINT meta_types_code_unique UNIQUE (code);

ALTER TABLE ONLY meta_types
    ADD CONSTRAINT meta_types_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_versions
    ADD CONSTRAINT meta_versions_meta_id_version_no_unique UNIQUE (meta_id, version_no);

ALTER TABLE ONLY meta_versions
    ADD CONSTRAINT meta_versions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY meta_views
    ADD CONSTRAINT meta_views_pkey PRIMARY KEY (user_id, meta_id);

ALTER TABLE ONLY metas
    ADD CONSTRAINT metas_code_unique UNIQUE (code);

ALTER TABLE ONLY metas
    ADD CONSTRAINT metas_pkey PRIMARY KEY (id);

ALTER TABLE ONLY password_reset_tokens
    ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);

ALTER TABLE ONLY patch_installs
    ADD CONSTRAINT patch_installs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY patch_metas
    ADD CONSTRAINT patch_metas_patch_id_meta_id_unique UNIQUE (patch_id, meta_id);

ALTER TABLE ONLY patch_metas
    ADD CONSTRAINT patch_metas_pkey PRIMARY KEY (id);

ALTER TABLE ONLY patches
    ADD CONSTRAINT patches_code_unique UNIQUE (code);

ALTER TABLE ONLY patches
    ADD CONSTRAINT patches_pkey PRIMARY KEY (id);

ALTER TABLE ONLY payment_requests
    ADD CONSTRAINT payment_requests_callback_token_unique UNIQUE (callback_token);

ALTER TABLE ONLY payment_requests
    ADD CONSTRAINT payment_requests_pkey PRIMARY KEY (id);

ALTER TABLE ONLY payments
    ADD CONSTRAINT payments_pkey PRIMARY KEY (id);

ALTER TABLE ONLY payments
    ADD CONSTRAINT payments_receipt_number_unique UNIQUE (receipt_number);

ALTER TABLE ONLY personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_pkey PRIMARY KEY (id);

ALTER TABLE ONLY personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_token_unique UNIQUE (token);

ALTER TABLE ONLY pm_projects
    ADD CONSTRAINT pm_projects_pkey PRIMARY KEY (id);

ALTER TABLE ONLY pm_tasks
    ADD CONSTRAINT pm_tasks_pkey PRIMARY KEY (id);

ALTER TABLE ONLY proc_item_categories
    ADD CONSTRAINT proc_item_categories_code_unique UNIQUE (code);

ALTER TABLE ONLY proc_item_categories
    ADD CONSTRAINT proc_item_categories_name_unique UNIQUE (name);

ALTER TABLE ONLY proc_item_categories
    ADD CONSTRAINT proc_item_categories_pkey PRIMARY KEY (id);

ALTER TABLE ONLY proc_items
    ADD CONSTRAINT proc_items_code_unique UNIQUE (code);

ALTER TABLE ONLY proc_items
    ADD CONSTRAINT proc_items_pkey PRIMARY KEY (id);

ALTER TABLE ONLY proc_order_line_deliveries
    ADD CONSTRAINT proc_order_line_deliveries_pkey PRIMARY KEY (id);

ALTER TABLE ONLY proc_purchase_order_lines
    ADD CONSTRAINT proc_purchase_order_lines_pkey PRIMARY KEY (id);

ALTER TABLE ONLY proc_purchase_orders
    ADD CONSTRAINT proc_purchase_orders_pkey PRIMARY KEY (id);

ALTER TABLE ONLY proc_purchase_orders
    ADD CONSTRAINT proc_purchase_orders_po_number_unique UNIQUE (po_number);

ALTER TABLE ONLY proc_purchase_requests
    ADD CONSTRAINT proc_purchase_requests_pkey PRIMARY KEY (id);

ALTER TABLE ONLY proc_purchase_requests
    ADD CONSTRAINT proc_purchase_requests_request_no_unique UNIQUE (request_no);

ALTER TABLE ONLY proc_supplier_terms
    ADD CONSTRAINT proc_supplier_terms_pkey PRIMARY KEY (id);

ALTER TABLE ONLY proc_supplier_terms
    ADD CONSTRAINT proc_supplier_terms_supplier_id_unique UNIQUE (supplier_id);

ALTER TABLE ONLY proc_supplier_types
    ADD CONSTRAINT proc_supplier_types_code_unique UNIQUE (code);

ALTER TABLE ONLY proc_supplier_types
    ADD CONSTRAINT proc_supplier_types_pkey PRIMARY KEY (id);

ALTER TABLE ONLY proc_suppliers
    ADD CONSTRAINT proc_suppliers_pkey PRIMARY KEY (id);

ALTER TABLE ONLY ratings
    ADD CONSTRAINT ratings_contract_id_side_unique UNIQUE (contract_id, side);

ALTER TABLE ONLY ratings
    ADD CONSTRAINT ratings_pkey PRIMARY KEY (id);

ALTER TABLE ONLY record_log
    ADD CONSTRAINT record_log_pkey PRIMARY KEY (id);

ALTER TABLE ONLY representation_requests
    ADD CONSTRAINT representation_requests_pkey PRIMARY KEY (id);

ALTER TABLE ONLY representation_requests
    ADD CONSTRAINT representation_requests_token_hash_unique UNIQUE (token_hash);

ALTER TABLE ONLY role_log
    ADD CONSTRAINT role_log_pkey PRIMARY KEY (id);

ALTER TABLE ONLY roles
    ADD CONSTRAINT roles_code_unique UNIQUE (code);

ALTER TABLE ONLY roles
    ADD CONSTRAINT roles_pkey PRIMARY KEY (id);

ALTER TABLE ONLY schedules
    ADD CONSTRAINT schedules_code_unique UNIQUE (code);

ALTER TABLE ONLY schedules
    ADD CONSTRAINT schedules_pkey PRIMARY KEY (id);

ALTER TABLE ONLY school_enquiries
    ADD CONSTRAINT school_enquiries_pkey PRIMARY KEY (id);

ALTER TABLE ONLY school_events
    ADD CONSTRAINT school_events_pkey PRIMARY KEY (id);

ALTER TABLE ONLY school_visit_requests
    ADD CONSTRAINT school_visit_requests_pkey PRIMARY KEY (id);

ALTER TABLE ONLY session_values
    ADD CONSTRAINT session_values_path_unique UNIQUE (path);

ALTER TABLE ONLY session_values
    ADD CONSTRAINT session_values_pkey PRIMARY KEY (id);

ALTER TABLE ONLY sessions
    ADD CONSTRAINT sessions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY sheet_syncs
    ADD CONSTRAINT sheet_syncs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY site_domains
    ADD CONSTRAINT site_domains_host_unique UNIQUE (host);

ALTER TABLE ONLY site_domains
    ADD CONSTRAINT site_domains_pkey PRIMARY KEY (id);

ALTER TABLE ONLY site_releases
    ADD CONSTRAINT site_releases_pkey PRIMARY KEY (id);

ALTER TABLE ONLY site_visits
    ADD CONSTRAINT site_visits_pkey PRIMARY KEY (id);

ALTER TABLE ONLY site_visits
    ADD CONSTRAINT site_visits_site_meta_id_path_day_unique UNIQUE (site_meta_id, path, day);

ALTER TABLE ONLY sms_messages
    ADD CONSTRAINT sms_messages_pkey PRIMARY KEY (id);

ALTER TABLE ONLY social_accounts
    ADD CONSTRAINT social_accounts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY social_accounts
    ADD CONSTRAINT social_accounts_provider_provider_id_unique UNIQUE (provider, provider_id);

ALTER TABLE ONLY social_contacts
    ADD CONSTRAINT social_contacts_integration_id_platform_sender_id_unique UNIQUE (integration_id, platform, sender_id);

ALTER TABLE ONLY social_contacts
    ADD CONSTRAINT social_contacts_pkey PRIMARY KEY (id);

ALTER TABLE ONLY tags
    ADD CONSTRAINT tags_name_unique UNIQUE (name);

ALTER TABLE ONLY tags
    ADD CONSTRAINT tags_pkey PRIMARY KEY (id);

ALTER TABLE ONLY tender_bidder_items
    ADD CONSTRAINT tender_bidder_items_bidder_id_item_id_unique UNIQUE (bidder_id, item_id);

ALTER TABLE ONLY tender_bidder_items
    ADD CONSTRAINT tender_bidder_items_pkey PRIMARY KEY (id);

ALTER TABLE ONLY tender_bidder_kpis
    ADD CONSTRAINT tender_bidder_kpis_bidder_id_kpi_id_unique UNIQUE (bidder_id, kpi_id);

ALTER TABLE ONLY tender_bidder_kpis
    ADD CONSTRAINT tender_bidder_kpis_pkey PRIMARY KEY (id);

ALTER TABLE ONLY tender_bidders
    ADD CONSTRAINT tender_bidders_pkey PRIMARY KEY (id);

ALTER TABLE ONLY tender_items
    ADD CONSTRAINT tender_items_pkey PRIMARY KEY (id);

ALTER TABLE ONLY tender_kpis
    ADD CONSTRAINT tender_kpis_pkey PRIMARY KEY (id);

ALTER TABLE ONLY tenders
    ADD CONSTRAINT tenders_pkey PRIMARY KEY (id);

ALTER TABLE ONLY tenders
    ADD CONSTRAINT tenders_tender_no_unique UNIQUE (tender_no);

ALTER TABLE ONLY translations
    ADD CONSTRAINT translations_pkey PRIMARY KEY (id);

ALTER TABLE ONLY translations
    ADD CONSTRAINT translations_table_name_row_id_field_locale_unique UNIQUE (table_name, row_id, field, locale);

ALTER TABLE ONLY user_integrations
    ADD CONSTRAINT user_integrations_pkey PRIMARY KEY (id);

ALTER TABLE ONLY user_integrations
    ADD CONSTRAINT user_integrations_user_id_provider_unique UNIQUE (user_id, provider);

ALTER TABLE ONLY user_notifications
    ADD CONSTRAINT user_notifications_pkey PRIMARY KEY (id);

ALTER TABLE ONLY user_roles
    ADD CONSTRAINT user_roles_pkey PRIMARY KEY (user_id, role_id);

ALTER TABLE ONLY users
    ADD CONSTRAINT users_email_unique UNIQUE (email);

ALTER TABLE ONLY users
    ADD CONSTRAINT users_pkey PRIMARY KEY (id);

ALTER TABLE ONLY users
    ADD CONSTRAINT users_registry_number_unique UNIQUE (registry_number);

ALTER TABLE ONLY wand_demo_requests
    ADD CONSTRAINT wand_demo_requests_pkey PRIMARY KEY (id);

ALTER TABLE ONLY web_contact_messages
    ADD CONSTRAINT web_contact_messages_pkey PRIMARY KEY (id);

ALTER TABLE ONLY wfm_status_log
    ADD CONSTRAINT wfm_status_log_pkey PRIMARY KEY (id);

ALTER TABLE ONLY wfm_status_permissions
    ADD CONSTRAINT wfm_status_permissions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY wfm_status_permissions
    ADD CONSTRAINT wfm_status_permissions_status_id_role_id_unique UNIQUE (status_id, role_id);

ALTER TABLE ONLY wfm_status
    ADD CONSTRAINT wfm_status_pkey PRIMARY KEY (id);

ALTER TABLE ONLY wfm_status
    ADD CONSTRAINT wfm_status_workflow_meta_id_code_unique UNIQUE (workflow_meta_id, code);

ALTER TABLE ONLY wfm_transition
    ADD CONSTRAINT wfm_transition_pkey PRIMARY KEY (id);

ALTER TABLE ONLY wfm_transition_roles
    ADD CONSTRAINT wfm_transition_roles_pkey PRIMARY KEY (id);

ALTER TABLE ONLY wfm_transition_roles
    ADD CONSTRAINT wfm_transition_roles_transition_id_role_id_unique UNIQUE (transition_id, role_id);

ALTER TABLE ONLY widgets
    ADD CONSTRAINT widgets_code_unique UNIQUE (code);

ALTER TABLE ONLY widgets
    ADD CONSTRAINT widgets_pkey PRIMARY KEY (id);

CREATE INDEX api_webhooks_customer_id_index ON api_webhooks USING btree (customer_id);

CREATE INDEX bank_accounts_integration_id_index ON bank_accounts USING btree (integration_id);

CREATE INDEX bank_transactions_bank_account_id_index ON bank_transactions USING btree (bank_account_id);

CREATE INDEX bank_transactions_matched_meta_id_matched_record_id_index ON bank_transactions USING btree (matched_meta_id, matched_record_id);

CREATE INDEX bank_transactions_posted_at_index ON bank_transactions USING btree (posted_at);

CREATE INDEX cache_expiration_index ON cache USING btree (expiration);

CREATE INDEX cache_locks_expiration_index ON cache_locks USING btree (expiration);

CREATE INDEX chat_members_user_id_index ON chat_members USING btree (user_id);

CREATE INDEX chat_messages_chat_id_id_index ON chat_messages USING btree (chat_id, id);

CREATE INDEX chat_posts_integration_id_index ON chat_posts USING btree (integration_id);

CREATE INDEX chat_posts_record_table_record_id_index ON chat_posts USING btree (record_table, record_id);

CREATE INDEX chat_posts_status_index ON chat_posts USING btree (status);

CREATE INDEX chats_last_message_at_index ON chats USING btree (last_message_at);

CREATE INDEX chats_social_contact_id_index ON chats USING btree (social_contact_id);

CREATE INDEX climb_bookings_booking_date_index ON climb_bookings USING btree (booking_date);

CREATE INDEX cm_alerts_owner_id_index ON cm_alerts USING btree (owner_id);

CREATE INDEX cm_contracts_owner_id_index ON cm_contracts USING btree (owner_id);

CREATE INDEX cm_performance_reviews_reviewer_id_index ON cm_performance_reviews USING btree (reviewer_id);

CREATE INDEX cm_progress_reports_owner_id_index ON cm_progress_reports USING btree (owner_id);

CREATE INDEX config_user_value_customer_id_index ON config_user_value USING btree (customer_id);

CREATE INDEX config_user_value_user_id_index ON config_user_value USING btree (user_id);

CREATE INDEX content_map_param_id_record_id_index ON content_map USING btree (param_id, record_id);

CREATE INDEX content_map_workflow_meta_id_record_id_index ON content_map USING btree (workflow_meta_id, record_id);

CREATE INDEX contents_type_id_index ON contents USING btree (type_id);

CREATE INDEX contract_disputes_status_index ON contract_disputes USING btree (status);

CREATE INDEX contract_steps_status_index ON contract_steps USING btree (status);

CREATE INDEX contracts_status_index ON contracts USING btree (status);

CREATE INDEX crm_activities_owner_id_index ON crm_activities USING btree (owner_id);

CREATE INDEX crm_complaints_assignee_id_index ON crm_complaints USING btree (assignee_id);

CREATE INDEX crm_customers_owner_id_index ON crm_customers USING btree (owner_id);

CREATE INDEX crm_customers_register_no_index ON crm_customers USING btree (register_no);

CREATE INDEX crm_leads_opportunity_id_index ON crm_leads USING btree (opportunity_id);

CREATE INDEX crm_leads_owner_id_index ON crm_leads USING btree (owner_id);

CREATE INDEX crm_opportunities_owner_id_index ON crm_opportunities USING btree (owner_id);

CREATE INDEX crm_quotations_owner_id_index ON crm_quotations USING btree (owner_id);

CREATE INDEX crm_quotations_sales_order_id_index ON crm_quotations USING btree (sales_order_id);

CREATE INDEX crm_sales_orders_owner_id_index ON crm_sales_orders USING btree (owner_id);

CREATE INDEX crm_task_reminders_owner_id_index ON crm_task_reminders USING btree (owner_id);

CREATE INDEX crm_tasks_owner_id_index ON crm_tasks USING btree (owner_id);

CREATE INDEX customer_domains_customer_id_index ON customer_domains USING btree (customer_id);

CREATE INDEX customer_invites_customer_id_index ON customer_invites USING btree (customer_id);

CREATE INDEX customer_users_customer_id_index ON customer_users USING btree (customer_id);

CREATE INDEX customer_users_user_id_index ON customer_users USING btree (user_id);

CREATE INDEX design_imports_provider_source_key_index ON design_imports USING btree (provider, source_key);

CREATE INDEX eam_asset_transactions_asset_id_txn_type_period_index ON eam_asset_transactions USING btree (asset_id, txn_type, period);

CREATE INDEX eam_audit_lines_asset_id_index ON eam_audit_lines USING btree (asset_id);

CREATE INDEX eam_audits_location_id_index ON eam_audits USING btree (location_id);

CREATE INDEX eam_journal_entries_account_code_entry_date_index ON eam_journal_entries USING btree (account_code, entry_date);

CREATE INDEX ebarimt_receipts_meta_id_record_id_index ON ebarimt_receipts USING btree (meta_id, record_id);

CREATE INDEX exchange_rates_currency_rate_date_index ON exchange_rates USING btree (currency, rate_date);

CREATE INDEX failed_jobs_connection_queue_failed_at_index ON failed_jobs USING btree (connection, queue, failed_at);

CREATE INDEX integrations_provider_index ON integrations USING btree (provider);

CREATE INDEX jobs_queue_index ON jobs USING btree (queue);

CREATE INDEX market_bids_status_index ON market_bids USING btree (status);

CREATE INDEX market_tenders_status_index ON market_tenders USING btree (status);

CREATE INDEX meta_actions_grid_meta_id_order_number_index ON meta_actions USING btree (grid_meta_id, order_number);

CREATE INDEX meta_meta_map_src_meta_id_src_param_id_type_index ON meta_meta_map USING btree (src_meta_id, src_param_id, type);

CREATE INDEX meta_params_main_meta_id_parent_id_order_number_index ON meta_params USING btree (main_meta_id, parent_id, order_number);

CREATE INDEX meta_shares_user_id_index ON meta_shares USING btree (user_id);

CREATE INDEX meta_styles_meta_id_order_number_index ON meta_styles USING btree (meta_id, order_number);

CREATE INDEX meta_versions_meta_id_hash_index ON meta_versions USING btree (meta_id, hash);

CREATE INDEX meta_versions_meta_id_index ON meta_versions USING btree (meta_id);

CREATE INDEX meta_views_user_id_viewed_at_index ON meta_views USING btree (user_id, viewed_at);

CREATE INDEX metas_table_name_index ON metas USING btree (table_name);

CREATE INDEX patch_installs_hash_index ON patch_installs USING btree (hash);

CREATE INDEX payment_requests_integration_id_index ON payment_requests USING btree (integration_id);

CREATE INDEX payment_requests_meta_id_record_id_index ON payment_requests USING btree (meta_id, record_id);

CREATE INDEX payment_requests_status_created_at_index ON payment_requests USING btree (status, created_at);

CREATE INDEX payments_status_index ON payments USING btree (status);

CREATE INDEX payments_subject_type_subject_id_index ON payments USING btree (subject_type, subject_id);

CREATE INDEX personal_access_tokens_customer_id_index ON personal_access_tokens USING btree (customer_id);

CREATE INDEX personal_access_tokens_expires_at_index ON personal_access_tokens USING btree (expires_at);

CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_index ON personal_access_tokens USING btree (tokenable_type, tokenable_id);

CREATE INDEX record_log_batch_id_index ON record_log USING btree (batch_id);

CREATE INDEX record_log_meta_id_created_at_index ON record_log USING btree (meta_id, created_at);

CREATE INDEX record_log_table_name_record_id_id_index ON record_log USING btree (table_name, record_id, id);

CREATE INDEX representation_requests_status_created_at_index ON representation_requests USING btree (status, created_at);

CREATE INDEX role_log_role_id_id_index ON role_log USING btree (role_id, id);

CREATE INDEX sessions_last_activity_index ON sessions USING btree (last_activity);

CREATE INDEX sessions_user_id_index ON sessions USING btree (user_id);

CREATE INDEX sheet_syncs_integration_id_index ON sheet_syncs USING btree (integration_id);

CREATE INDEX sheet_syncs_meta_id_index ON sheet_syncs USING btree (meta_id);

CREATE INDEX site_releases_param_id_publish_at_index ON site_releases USING btree (param_id, publish_at);

CREATE INDEX site_releases_publish_at_index ON site_releases USING btree (publish_at);

CREATE INDEX site_visits_site_meta_id_day_index ON site_visits USING btree (site_meta_id, day);

CREATE INDEX sms_messages_record_table_record_id_index ON sms_messages USING btree (record_table, record_id);

CREATE INDEX sms_messages_status_index ON sms_messages USING btree (status);

CREATE INDEX social_contacts_chat_id_index ON social_contacts USING btree (chat_id);

CREATE INDEX translations_meta_id_locale_index ON translations USING btree (meta_id, locale);

CREATE INDEX user_notifications_user_id_read_at_index ON user_notifications USING btree (user_id, read_at);

CREATE INDEX wfm_status_log_workflow_meta_id_record_id_index ON wfm_status_log USING btree (workflow_meta_id, record_id);

CREATE TRIGGER config_user_value_check BEFORE INSERT OR UPDATE ON config_user_value FOR EACH ROW EXECUTE FUNCTION config_user_value_check();

ALTER TABLE ONLY api_webhooks
    ADD CONSTRAINT api_webhooks_token_id_foreign FOREIGN KEY (token_id) REFERENCES personal_access_tokens(id) ON DELETE CASCADE;

ALTER TABLE ONLY cal_events
    ADD CONSTRAINT cal_events_room_id_foreign FOREIGN KEY (room_id) REFERENCES cal_rooms(id);

ALTER TABLE ONLY chat_members
    ADD CONSTRAINT chat_members_chat_id_foreign FOREIGN KEY (chat_id) REFERENCES chats(id) ON DELETE CASCADE;

ALTER TABLE ONLY chat_members
    ADD CONSTRAINT chat_members_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

ALTER TABLE ONLY chat_messages
    ADD CONSTRAINT chat_messages_chat_id_foreign FOREIGN KEY (chat_id) REFERENCES chats(id) ON DELETE CASCADE;

ALTER TABLE ONLY chat_messages
    ADD CONSTRAINT chat_messages_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY chats
    ADD CONSTRAINT chats_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY climb_bookings
    ADD CONSTRAINT climb_bookings_session_id_foreign FOREIGN KEY (session_id) REFERENCES climb_sessions(id) ON DELETE CASCADE;

ALTER TABLE ONLY cm_alerts
    ADD CONSTRAINT cm_alerts_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES cm_contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY cm_collaterals
    ADD CONSTRAINT cm_collaterals_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES cm_contracts(id) ON DELETE RESTRICT;

ALTER TABLE ONLY cm_collaterals
    ADD CONSTRAINT cm_collaterals_party_id_foreign FOREIGN KEY (party_id) REFERENCES cm_contract_parties(id) ON DELETE SET NULL;

ALTER TABLE ONLY cm_completion_act_lines
    ADD CONSTRAINT cm_completion_act_lines_act_id_foreign FOREIGN KEY (act_id) REFERENCES cm_completion_acts(id) ON DELETE CASCADE;

ALTER TABLE ONLY cm_completion_act_lines
    ADD CONSTRAINT cm_completion_act_lines_contract_line_id_foreign FOREIGN KEY (contract_line_id) REFERENCES cm_contract_lines(id) ON DELETE SET NULL;

ALTER TABLE ONLY cm_completion_act_lines
    ADD CONSTRAINT cm_completion_act_lines_item_id_foreign FOREIGN KEY (item_id) REFERENCES proc_items(id) ON DELETE RESTRICT;

ALTER TABLE ONLY cm_completion_acts
    ADD CONSTRAINT cm_completion_acts_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES cm_contracts(id) ON DELETE RESTRICT;

ALTER TABLE ONLY cm_contract_lines
    ADD CONSTRAINT cm_contract_lines_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES cm_contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY cm_contract_lines
    ADD CONSTRAINT cm_contract_lines_item_id_foreign FOREIGN KEY (item_id) REFERENCES proc_items(id) ON DELETE RESTRICT;

ALTER TABLE ONLY cm_contract_parties
    ADD CONSTRAINT cm_contract_parties_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES cm_contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY cm_contract_parties
    ADD CONSTRAINT cm_contract_parties_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE SET NULL;

ALTER TABLE ONLY cm_contract_parties
    ADD CONSTRAINT cm_contract_parties_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES proc_suppliers(id) ON DELETE SET NULL;

ALTER TABLE ONLY cm_contract_penalties
    ADD CONSTRAINT cm_contract_penalties_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES cm_contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY cm_contract_penalties
    ADD CONSTRAINT cm_contract_penalties_penalty_type_id_foreign FOREIGN KEY (penalty_type_id) REFERENCES cm_penalty_types(id) ON DELETE SET NULL;

ALTER TABLE ONLY cm_contract_terms
    ADD CONSTRAINT cm_contract_terms_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES cm_contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY cm_contract_terms
    ADD CONSTRAINT cm_contract_terms_template_id_foreign FOREIGN KEY (template_id) REFERENCES cm_term_templates(id) ON DELETE SET NULL;

ALTER TABLE ONLY cm_contracts
    ADD CONSTRAINT cm_contracts_contract_type_id_foreign FOREIGN KEY (contract_type_id) REFERENCES cm_contract_types(id) ON DELETE SET NULL;

ALTER TABLE ONLY cm_contracts
    ADD CONSTRAINT cm_contracts_status_id_foreign FOREIGN KEY (status_id) REFERENCES wfm_status(id) ON DELETE SET NULL;

ALTER TABLE ONLY cm_extensions
    ADD CONSTRAINT cm_extensions_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES cm_contracts(id) ON DELETE RESTRICT;

ALTER TABLE ONLY cm_fines
    ADD CONSTRAINT cm_fines_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES cm_contracts(id) ON DELETE RESTRICT;

ALTER TABLE ONLY cm_fines
    ADD CONSTRAINT cm_fines_party_id_foreign FOREIGN KEY (party_id) REFERENCES cm_contract_parties(id) ON DELETE SET NULL;

ALTER TABLE ONLY cm_fines
    ADD CONSTRAINT cm_fines_penalty_id_foreign FOREIGN KEY (penalty_id) REFERENCES cm_contract_penalties(id) ON DELETE SET NULL;

ALTER TABLE ONLY cm_payment_schedules
    ADD CONSTRAINT cm_payment_schedules_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES cm_contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY cm_payments
    ADD CONSTRAINT cm_payments_act_id_foreign FOREIGN KEY (act_id) REFERENCES cm_completion_acts(id) ON DELETE SET NULL;

ALTER TABLE ONLY cm_payments
    ADD CONSTRAINT cm_payments_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES cm_contracts(id) ON DELETE RESTRICT;

ALTER TABLE ONLY cm_payments
    ADD CONSTRAINT cm_payments_schedule_id_foreign FOREIGN KEY (schedule_id) REFERENCES cm_payment_schedules(id) ON DELETE SET NULL;

ALTER TABLE ONLY cm_performance_reviews
    ADD CONSTRAINT cm_performance_reviews_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES cm_contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY cm_performance_reviews
    ADD CONSTRAINT cm_performance_reviews_party_id_foreign FOREIGN KEY (party_id) REFERENCES cm_contract_parties(id) ON DELETE SET NULL;

ALTER TABLE ONLY cm_progress_reports
    ADD CONSTRAINT cm_progress_reports_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES cm_contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY cm_terminations
    ADD CONSTRAINT cm_terminations_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES cm_contracts(id) ON DELETE RESTRICT;

ALTER TABLE ONLY companies
    ADD CONSTRAINT companies_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY company_invites
    ADD CONSTRAINT company_invites_company_id_foreign FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE;

ALTER TABLE ONLY company_invites
    ADD CONSTRAINT company_invites_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE;

ALTER TABLE ONLY company_invites
    ADD CONSTRAINT company_invites_used_by_foreign FOREIGN KEY (used_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY company_members
    ADD CONSTRAINT company_members_company_id_foreign FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE;

ALTER TABLE ONLY company_members
    ADD CONSTRAINT company_members_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

ALTER TABLE ONLY config_user_value
    ADD CONSTRAINT config_user_value_config_id_foreign FOREIGN KEY (config_id) REFERENCES config(id) ON DELETE CASCADE;

ALTER TABLE ONLY config_user_value
    ADD CONSTRAINT config_user_value_config_value_id_foreign FOREIGN KEY (config_value_id) REFERENCES config_value(id) ON DELETE SET NULL;

ALTER TABLE ONLY config_value
    ADD CONSTRAINT config_value_config_id_foreign FOREIGN KEY (config_id) REFERENCES config(id) ON DELETE CASCADE;

ALTER TABLE ONLY content_map
    ADD CONSTRAINT content_map_content_id_foreign FOREIGN KEY (content_id) REFERENCES contents(id) ON DELETE CASCADE;

ALTER TABLE ONLY contents
    ADD CONSTRAINT contents_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY contract_disputes
    ADD CONSTRAINT contract_disputes_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY contract_disputes
    ADD CONSTRAINT contract_disputes_decided_by_foreign FOREIGN KEY (decided_by) REFERENCES users(id);

ALTER TABLE ONLY contract_disputes
    ADD CONSTRAINT contract_disputes_opened_by_foreign FOREIGN KEY (opened_by) REFERENCES users(id);

ALTER TABLE ONLY contract_events
    ADD CONSTRAINT contract_events_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY contract_events
    ADD CONSTRAINT contract_events_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id);

ALTER TABLE ONLY contract_items
    ADD CONSTRAINT contract_items_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY contract_signatures
    ADD CONSTRAINT contract_signatures_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY contract_signatures
    ADD CONSTRAINT contract_signatures_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id);

ALTER TABLE ONLY contract_steps
    ADD CONSTRAINT contract_steps_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY contracts
    ADD CONSTRAINT contracts_buyer_company_id_foreign FOREIGN KEY (buyer_company_id) REFERENCES companies(id);

ALTER TABLE ONLY contracts
    ADD CONSTRAINT contracts_buyer_user_id_foreign FOREIGN KEY (buyer_user_id) REFERENCES users(id);

ALTER TABLE ONLY contracts
    ADD CONSTRAINT contracts_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id);

ALTER TABLE ONLY contracts
    ADD CONSTRAINT contracts_vendor_company_id_foreign FOREIGN KEY (vendor_company_id) REFERENCES companies(id);

ALTER TABLE ONLY contracts
    ADD CONSTRAINT contracts_vendor_user_id_foreign FOREIGN KEY (vendor_user_id) REFERENCES users(id);

ALTER TABLE ONLY crm_activities
    ADD CONSTRAINT crm_activities_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE CASCADE;

ALTER TABLE ONLY crm_activities
    ADD CONSTRAINT crm_activities_lead_id_foreign FOREIGN KEY (lead_id) REFERENCES crm_leads(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_activities
    ADD CONSTRAINT crm_activities_opportunity_id_foreign FOREIGN KEY (opportunity_id) REFERENCES crm_opportunities(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_addresses
    ADD CONSTRAINT crm_addresses_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE CASCADE;

ALTER TABLE ONLY crm_complaints
    ADD CONSTRAINT crm_complaints_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE RESTRICT;

ALTER TABLE ONLY crm_complaints
    ADD CONSTRAINT crm_complaints_status_id_foreign FOREIGN KEY (status_id) REFERENCES wfm_status(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_contacts
    ADD CONSTRAINT crm_contacts_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE CASCADE;

ALTER TABLE ONLY crm_customer_type_dtl
    ADD CONSTRAINT crm_customer_type_dtl_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE CASCADE;

ALTER TABLE ONLY crm_customer_type_dtl
    ADD CONSTRAINT crm_customer_type_dtl_customer_type_id_foreign FOREIGN KEY (customer_type_id) REFERENCES crm_customer_types(id) ON DELETE RESTRICT;

ALTER TABLE ONLY crm_customers
    ADD CONSTRAINT crm_customers_category_id_foreign FOREIGN KEY (category_id) REFERENCES crm_customer_categories(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_customers
    ADD CONSTRAINT crm_customers_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES proc_suppliers(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_feedback
    ADD CONSTRAINT crm_feedback_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE CASCADE;

ALTER TABLE ONLY crm_invoice_lines
    ADD CONSTRAINT crm_invoice_lines_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES crm_invoices(id) ON DELETE CASCADE;

ALTER TABLE ONLY crm_invoice_lines
    ADD CONSTRAINT crm_invoice_lines_item_id_foreign FOREIGN KEY (item_id) REFERENCES proc_items(id) ON DELETE RESTRICT;

ALTER TABLE ONLY crm_invoice_lines
    ADD CONSTRAINT crm_invoice_lines_price_line_id_foreign FOREIGN KEY (price_line_id) REFERENCES crm_price_list_lines(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_invoices
    ADD CONSTRAINT crm_invoices_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE RESTRICT;

ALTER TABLE ONLY crm_invoices
    ADD CONSTRAINT crm_invoices_sales_order_id_foreign FOREIGN KEY (sales_order_id) REFERENCES crm_sales_orders(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_lead_conversions
    ADD CONSTRAINT crm_lead_conversions_category_id_foreign FOREIGN KEY (category_id) REFERENCES crm_customer_categories(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_lead_conversions
    ADD CONSTRAINT crm_lead_conversions_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_lead_conversions
    ADD CONSTRAINT crm_lead_conversions_lead_id_foreign FOREIGN KEY (lead_id) REFERENCES crm_leads(id) ON DELETE CASCADE;

ALTER TABLE ONLY crm_lead_conversions
    ADD CONSTRAINT crm_lead_conversions_opportunity_id_foreign FOREIGN KEY (opportunity_id) REFERENCES crm_opportunities(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_leads
    ADD CONSTRAINT crm_leads_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_leads
    ADD CONSTRAINT crm_leads_status_id_foreign FOREIGN KEY (status_id) REFERENCES wfm_status(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_opportunities
    ADD CONSTRAINT crm_opportunities_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE RESTRICT;

ALTER TABLE ONLY crm_opportunities
    ADD CONSTRAINT crm_opportunities_lead_id_foreign FOREIGN KEY (lead_id) REFERENCES crm_leads(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_payments
    ADD CONSTRAINT crm_payments_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE RESTRICT;

ALTER TABLE ONLY crm_payments
    ADD CONSTRAINT crm_payments_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES crm_invoices(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_price_list_lines
    ADD CONSTRAINT crm_price_list_lines_item_id_foreign FOREIGN KEY (item_id) REFERENCES proc_items(id) ON DELETE RESTRICT;

ALTER TABLE ONLY crm_price_list_lines
    ADD CONSTRAINT crm_price_list_lines_price_list_id_foreign FOREIGN KEY (price_list_id) REFERENCES crm_price_lists(id) ON DELETE CASCADE;

ALTER TABLE ONLY crm_price_lists
    ADD CONSTRAINT crm_price_lists_customer_category_id_foreign FOREIGN KEY (customer_category_id) REFERENCES crm_customer_categories(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_quotation_lines
    ADD CONSTRAINT crm_quotation_lines_item_id_foreign FOREIGN KEY (item_id) REFERENCES proc_items(id) ON DELETE RESTRICT;

ALTER TABLE ONLY crm_quotation_lines
    ADD CONSTRAINT crm_quotation_lines_price_line_id_foreign FOREIGN KEY (price_line_id) REFERENCES crm_price_list_lines(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_quotation_lines
    ADD CONSTRAINT crm_quotation_lines_quotation_id_foreign FOREIGN KEY (quotation_id) REFERENCES crm_quotations(id) ON DELETE CASCADE;

ALTER TABLE ONLY crm_quotations
    ADD CONSTRAINT crm_quotations_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE RESTRICT;

ALTER TABLE ONLY crm_quotations
    ADD CONSTRAINT crm_quotations_opportunity_id_foreign FOREIGN KEY (opportunity_id) REFERENCES crm_opportunities(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_quotations
    ADD CONSTRAINT crm_quotations_status_id_foreign FOREIGN KEY (status_id) REFERENCES wfm_status(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_sales_order_lines
    ADD CONSTRAINT crm_sales_order_lines_item_id_foreign FOREIGN KEY (item_id) REFERENCES proc_items(id) ON DELETE RESTRICT;

ALTER TABLE ONLY crm_sales_order_lines
    ADD CONSTRAINT crm_sales_order_lines_price_line_id_foreign FOREIGN KEY (price_line_id) REFERENCES crm_price_list_lines(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_sales_order_lines
    ADD CONSTRAINT crm_sales_order_lines_sales_order_id_foreign FOREIGN KEY (sales_order_id) REFERENCES crm_sales_orders(id) ON DELETE CASCADE;

ALTER TABLE ONLY crm_sales_orders
    ADD CONSTRAINT crm_sales_orders_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE RESTRICT;

ALTER TABLE ONLY crm_sales_orders
    ADD CONSTRAINT crm_sales_orders_quotation_id_foreign FOREIGN KEY (quotation_id) REFERENCES crm_quotations(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_task_reminders
    ADD CONSTRAINT crm_task_reminders_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE SET NULL;

ALTER TABLE ONLY crm_task_reminders
    ADD CONSTRAINT crm_task_reminders_task_id_foreign FOREIGN KEY (task_id) REFERENCES crm_tasks(id) ON DELETE CASCADE;

ALTER TABLE ONLY crm_tasks
    ADD CONSTRAINT crm_tasks_customer_id_foreign FOREIGN KEY (customer_id) REFERENCES crm_customers(id) ON DELETE CASCADE;

ALTER TABLE ONLY crm_tasks
    ADD CONSTRAINT crm_tasks_opportunity_id_foreign FOREIGN KEY (opportunity_id) REFERENCES crm_opportunities(id) ON DELETE SET NULL;

ALTER TABLE ONLY cx_invoice_lines
    ADD CONSTRAINT cx_invoice_lines_invoice_id_foreign FOREIGN KEY (invoice_id) REFERENCES cx_invoices(id) ON DELETE CASCADE;

ALTER TABLE ONLY eam_asset_transactions
    ADD CONSTRAINT eam_asset_transactions_asset_id_foreign FOREIGN KEY (asset_id) REFERENCES eam_assets(id);

ALTER TABLE ONLY eam_asset_transactions
    ADD CONSTRAINT eam_asset_transactions_work_order_id_foreign FOREIGN KEY (work_order_id) REFERENCES eam_work_orders(id) ON DELETE SET NULL;

ALTER TABLE ONLY eam_asset_transfers
    ADD CONSTRAINT eam_asset_transfers_asset_id_foreign FOREIGN KEY (asset_id) REFERENCES eam_assets(id) ON DELETE CASCADE;

ALTER TABLE ONLY eam_asset_transfers
    ADD CONSTRAINT eam_asset_transfers_from_location_id_foreign FOREIGN KEY (from_location_id) REFERENCES eam_locations(id) ON DELETE SET NULL;

ALTER TABLE ONLY eam_asset_transfers
    ADD CONSTRAINT eam_asset_transfers_to_location_id_foreign FOREIGN KEY (to_location_id) REFERENCES eam_locations(id);

ALTER TABLE ONLY eam_assets
    ADD CONSTRAINT eam_assets_category_id_foreign FOREIGN KEY (category_id) REFERENCES eam_categories(id) ON DELETE SET NULL;

ALTER TABLE ONLY eam_assets
    ADD CONSTRAINT eam_assets_location_id_foreign FOREIGN KEY (location_id) REFERENCES eam_locations(id) ON DELETE SET NULL;

ALTER TABLE ONLY eam_audit_lines
    ADD CONSTRAINT eam_audit_lines_audit_id_foreign FOREIGN KEY (audit_id) REFERENCES eam_audits(id) ON DELETE CASCADE;

ALTER TABLE ONLY eam_journal_entries
    ADD CONSTRAINT eam_journal_entries_asset_id_foreign FOREIGN KEY (asset_id) REFERENCES eam_assets(id);

ALTER TABLE ONLY eam_journal_entries
    ADD CONSTRAINT eam_journal_entries_transaction_id_foreign FOREIGN KEY (transaction_id) REFERENCES eam_asset_transactions(id);

ALTER TABLE ONLY eam_locations
    ADD CONSTRAINT eam_locations_parent_id_foreign FOREIGN KEY (parent_id) REFERENCES eam_locations(id) ON DELETE SET NULL;

ALTER TABLE ONLY eam_meter_readings
    ADD CONSTRAINT eam_meter_readings_asset_id_foreign FOREIGN KEY (asset_id) REFERENCES eam_assets(id) ON DELETE CASCADE;

ALTER TABLE ONLY eam_pm_plans
    ADD CONSTRAINT eam_pm_plans_asset_id_foreign FOREIGN KEY (asset_id) REFERENCES eam_assets(id) ON DELETE CASCADE;

ALTER TABLE ONLY eam_work_order_parts
    ADD CONSTRAINT eam_work_order_parts_work_order_id_foreign FOREIGN KEY (work_order_id) REFERENCES eam_work_orders(id) ON DELETE CASCADE;

ALTER TABLE ONLY eam_work_orders
    ADD CONSTRAINT eam_work_orders_asset_id_foreign FOREIGN KEY (asset_id) REFERENCES eam_assets(id) ON DELETE CASCADE;

ALTER TABLE ONLY eam_work_orders
    ADD CONSTRAINT eam_work_orders_pm_plan_id_foreign FOREIGN KEY (pm_plan_id) REFERENCES eam_pm_plans(id) ON DELETE SET NULL;

ALTER TABLE ONLY escrow_entries
    ADD CONSTRAINT escrow_entries_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY escrow_entries
    ADD CONSTRAINT escrow_entries_contract_step_id_foreign FOREIGN KEY (contract_step_id) REFERENCES contract_steps(id) ON DELETE CASCADE;

ALTER TABLE ONLY escrow_entries
    ADD CONSTRAINT escrow_entries_payment_id_foreign FOREIGN KEY (payment_id) REFERENCES payments(id);

ALTER TABLE ONLY escrow_entries
    ADD CONSTRAINT escrow_entries_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id);

ALTER TABLE ONLY lms_courses
    ADD CONSTRAINT lms_courses_instructor_id_foreign FOREIGN KEY (instructor_id) REFERENCES lms_instructors(id);

ALTER TABLE ONLY lms_enrollments
    ADD CONSTRAINT lms_enrollments_course_id_foreign FOREIGN KEY (course_id) REFERENCES lms_courses(id);

ALTER TABLE ONLY lms_enrollments
    ADD CONSTRAINT lms_enrollments_student_id_foreign FOREIGN KEY (student_id) REFERENCES lms_students(id);

ALTER TABLE ONLY lms_lessons
    ADD CONSTRAINT lms_lessons_course_id_foreign FOREIGN KEY (course_id) REFERENCES lms_courses(id) ON DELETE CASCADE;

ALTER TABLE ONLY lms_sessions
    ADD CONSTRAINT lms_sessions_course_id_foreign FOREIGN KEY (course_id) REFERENCES lms_courses(id);

ALTER TABLE ONLY market_bid_lines
    ADD CONSTRAINT market_bid_lines_bid_id_foreign FOREIGN KEY (bid_id) REFERENCES market_bids(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_bid_lines
    ADD CONSTRAINT market_bid_lines_tender_item_id_foreign FOREIGN KEY (tender_item_id) REFERENCES market_tender_items(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_bid_specs
    ADD CONSTRAINT market_bid_specs_bid_id_foreign FOREIGN KEY (bid_id) REFERENCES market_bids(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_bid_specs
    ADD CONSTRAINT market_bid_specs_content_id_foreign FOREIGN KEY (content_id) REFERENCES contents(id);

ALTER TABLE ONLY market_bid_specs
    ADD CONSTRAINT market_bid_specs_override_by_foreign FOREIGN KEY (override_by) REFERENCES users(id);

ALTER TABLE ONLY market_bid_specs
    ADD CONSTRAINT market_bid_specs_tender_spec_id_foreign FOREIGN KEY (tender_spec_id) REFERENCES market_tender_specs(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_bids
    ADD CONSTRAINT market_bids_company_id_foreign FOREIGN KEY (company_id) REFERENCES companies(id);

ALTER TABLE ONLY market_bids
    ADD CONSTRAINT market_bids_submitted_by_foreign FOREIGN KEY (submitted_by) REFERENCES users(id);

ALTER TABLE ONLY market_bids
    ADD CONSTRAINT market_bids_tender_id_foreign FOREIGN KEY (tender_id) REFERENCES market_tenders(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_bids
    ADD CONSTRAINT market_bids_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id);

ALTER TABLE ONLY market_categories
    ADD CONSTRAINT market_categories_parent_id_foreign FOREIGN KEY (parent_id) REFERENCES market_categories(id) ON DELETE SET NULL;

ALTER TABLE ONLY market_category_follows
    ADD CONSTRAINT market_category_follows_category_id_foreign FOREIGN KEY (category_id) REFERENCES market_categories(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_category_follows
    ADD CONSTRAINT market_category_follows_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_category_specs
    ADD CONSTRAINT market_category_specs_category_id_foreign FOREIGN KEY (category_id) REFERENCES market_categories(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_tender_applications
    ADD CONSTRAINT market_tender_applications_applicant_user_id_foreign FOREIGN KEY (applicant_user_id) REFERENCES users(id);

ALTER TABLE ONLY market_tender_applications
    ADD CONSTRAINT market_tender_applications_company_id_foreign FOREIGN KEY (company_id) REFERENCES companies(id);

ALTER TABLE ONLY market_tender_applications
    ADD CONSTRAINT market_tender_applications_decided_by_foreign FOREIGN KEY (decided_by) REFERENCES users(id);

ALTER TABLE ONLY market_tender_applications
    ADD CONSTRAINT market_tender_applications_tender_id_foreign FOREIGN KEY (tender_id) REFERENCES market_tenders(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_tender_applications
    ADD CONSTRAINT market_tender_applications_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id);

ALTER TABLE ONLY market_tender_awards
    ADD CONSTRAINT market_tender_awards_bid_id_foreign FOREIGN KEY (bid_id) REFERENCES market_bids(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_tender_awards
    ADD CONSTRAINT market_tender_awards_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES contracts(id) ON DELETE SET NULL;

ALTER TABLE ONLY market_tender_awards
    ADD CONSTRAINT market_tender_awards_tender_id_foreign FOREIGN KEY (tender_id) REFERENCES market_tenders(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_tender_awards
    ADD CONSTRAINT market_tender_awards_tender_item_id_foreign FOREIGN KEY (tender_item_id) REFERENCES market_tender_items(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_tender_events
    ADD CONSTRAINT market_tender_events_tender_id_foreign FOREIGN KEY (tender_id) REFERENCES market_tenders(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_tender_events
    ADD CONSTRAINT market_tender_events_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id);

ALTER TABLE ONLY market_tender_files
    ADD CONSTRAINT market_tender_files_content_id_foreign FOREIGN KEY (content_id) REFERENCES contents(id);

ALTER TABLE ONLY market_tender_files
    ADD CONSTRAINT market_tender_files_tender_id_foreign FOREIGN KEY (tender_id) REFERENCES market_tenders(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_tender_files
    ADD CONSTRAINT market_tender_files_tender_item_id_foreign FOREIGN KEY (tender_item_id) REFERENCES market_tender_items(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_tender_items
    ADD CONSTRAINT market_tender_items_category_id_foreign FOREIGN KEY (category_id) REFERENCES market_categories(id) ON DELETE SET NULL;

ALTER TABLE ONLY market_tender_items
    ADD CONSTRAINT market_tender_items_tender_id_foreign FOREIGN KEY (tender_id) REFERENCES market_tenders(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_tender_messages
    ADD CONSTRAINT market_tender_messages_bid_id_foreign FOREIGN KEY (bid_id) REFERENCES market_bids(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_tender_messages
    ADD CONSTRAINT market_tender_messages_tender_id_foreign FOREIGN KEY (tender_id) REFERENCES market_tenders(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_tender_messages
    ADD CONSTRAINT market_tender_messages_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id);

ALTER TABLE ONLY market_tender_specs
    ADD CONSTRAINT market_tender_specs_tender_item_id_foreign FOREIGN KEY (tender_item_id) REFERENCES market_tender_items(id) ON DELETE CASCADE;

ALTER TABLE ONLY market_tenders
    ADD CONSTRAINT market_tenders_category_id_foreign FOREIGN KEY (category_id) REFERENCES market_categories(id) ON DELETE SET NULL;

ALTER TABLE ONLY market_tenders
    ADD CONSTRAINT market_tenders_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id);

ALTER TABLE ONLY market_tenders
    ADD CONSTRAINT market_tenders_organizer_company_id_foreign FOREIGN KEY (organizer_company_id) REFERENCES companies(id);

ALTER TABLE ONLY market_tenders
    ADD CONSTRAINT market_tenders_organizer_user_id_foreign FOREIGN KEY (organizer_user_id) REFERENCES users(id);

ALTER TABLE ONLY meta_actions
    ADD CONSTRAINT meta_actions_form_meta_id_foreign FOREIGN KEY (form_meta_id) REFERENCES metas(id) ON DELETE SET NULL;

ALTER TABLE ONLY meta_actions
    ADD CONSTRAINT meta_actions_get_meta_id_foreign FOREIGN KEY (get_meta_id) REFERENCES metas(id) ON DELETE SET NULL;

ALTER TABLE ONLY meta_actions
    ADD CONSTRAINT meta_actions_grid_meta_id_foreign FOREIGN KEY (grid_meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_apps
    ADD CONSTRAINT meta_apps_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_calendars
    ADD CONSTRAINT meta_calendars_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_datagrids
    ADD CONSTRAINT meta_datagrids_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_forms
    ADD CONSTRAINT meta_forms_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_forms
    ADD CONSTRAINT meta_forms_print_meta_id_foreign FOREIGN KEY (print_meta_id) REFERENCES metas(id) ON DELETE SET NULL;

ALTER TABLE ONLY meta_meta_map
    ADD CONSTRAINT meta_meta_map_src_meta_id_foreign FOREIGN KEY (src_meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_meta_map
    ADD CONSTRAINT meta_meta_map_src_param_id_foreign FOREIGN KEY (src_param_id) REFERENCES meta_params(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_meta_map
    ADD CONSTRAINT meta_meta_map_trg_meta_id_foreign FOREIGN KEY (trg_meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_meta_map
    ADD CONSTRAINT meta_meta_map_trg_param_id_foreign FOREIGN KEY (trg_param_id) REFERENCES meta_params(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_notification_map
    ADD CONSTRAINT meta_notification_map_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE SET NULL;

ALTER TABLE ONLY meta_notification_map
    ADD CONSTRAINT meta_notification_map_notification_id_foreign FOREIGN KEY (notification_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_notification_map
    ADD CONSTRAINT meta_notification_map_status_id_foreign FOREIGN KEY (status_id) REFERENCES wfm_status(id) ON DELETE SET NULL;

ALTER TABLE ONLY meta_param_map
    ADD CONSTRAINT meta_param_map_meta_map_id_foreign FOREIGN KEY (meta_map_id) REFERENCES meta_meta_map(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_param_map
    ADD CONSTRAINT meta_param_map_src_param_id_foreign FOREIGN KEY (src_param_id) REFERENCES meta_params(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_param_map
    ADD CONSTRAINT meta_param_map_trg_param_id_foreign FOREIGN KEY (trg_param_id) REFERENCES meta_params(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_params
    ADD CONSTRAINT meta_params_main_meta_id_foreign FOREIGN KEY (main_meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_params
    ADD CONSTRAINT meta_params_parent_id_foreign FOREIGN KEY (parent_id) REFERENCES meta_params(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_params
    ADD CONSTRAINT meta_params_ref_meta_id_foreign FOREIGN KEY (ref_meta_id) REFERENCES metas(id) ON DELETE SET NULL;

ALTER TABLE ONLY meta_permissions
    ADD CONSTRAINT meta_permissions_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_permissions
    ADD CONSTRAINT meta_permissions_role_id_foreign FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_process_behaviour
    ADD CONSTRAINT meta_process_behaviour_workflow_id_foreign FOREIGN KEY (workflow_id) REFERENCES meta_process_workflow(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_process_transition
    ADD CONSTRAINT meta_process_transition_main_process_id_foreign FOREIGN KEY (main_process_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_process_transition
    ADD CONSTRAINT meta_process_transition_source_id_foreign FOREIGN KEY (source_id) REFERENCES meta_process_workflow(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_process_transition
    ADD CONSTRAINT meta_process_transition_target_id_foreign FOREIGN KEY (target_id) REFERENCES meta_process_workflow(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_process_workflow
    ADD CONSTRAINT meta_process_workflow_main_process_id_foreign FOREIGN KEY (main_process_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_process_workflow
    ADD CONSTRAINT meta_process_workflow_process_id_foreign FOREIGN KEY (process_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_schedules
    ADD CONSTRAINT meta_schedules_process_id_foreign FOREIGN KEY (process_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_schedules
    ADD CONSTRAINT meta_schedules_schedule_id_foreign FOREIGN KEY (schedule_id) REFERENCES schedules(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_schedules
    ADD CONSTRAINT meta_schedules_view_id_foreign FOREIGN KEY (view_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_shares
    ADD CONSTRAINT meta_shares_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_stars
    ADD CONSTRAINT meta_stars_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_structures
    ADD CONSTRAINT meta_structures_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_styles
    ADD CONSTRAINT meta_styles_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_styles
    ADD CONSTRAINT meta_styles_param_id_foreign FOREIGN KEY (param_id) REFERENCES meta_params(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_tag_map
    ADD CONSTRAINT meta_tag_map_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_tag_map
    ADD CONSTRAINT meta_tag_map_tag_id_foreign FOREIGN KEY (tag_id) REFERENCES tags(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_types
    ADD CONSTRAINT meta_types_parent_id_foreign FOREIGN KEY (parent_id) REFERENCES meta_types(id) ON DELETE CASCADE;

ALTER TABLE ONLY meta_versions
    ADD CONSTRAINT meta_versions_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY meta_views
    ADD CONSTRAINT meta_views_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY metas
    ADD CONSTRAINT metas_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id);

ALTER TABLE ONLY metas
    ADD CONSTRAINT metas_ref_meta_id_foreign FOREIGN KEY (ref_meta_id) REFERENCES metas(id) ON DELETE SET NULL;

ALTER TABLE ONLY metas
    ADD CONSTRAINT metas_sub_meta_type_id_foreign FOREIGN KEY (sub_meta_type_id) REFERENCES meta_types(id) ON DELETE SET NULL;

ALTER TABLE ONLY metas
    ADD CONSTRAINT metas_type_id_foreign FOREIGN KEY (type_id) REFERENCES meta_types(id);

ALTER TABLE ONLY metas
    ADD CONSTRAINT metas_updated_by_foreign FOREIGN KEY (updated_by) REFERENCES users(id);

ALTER TABLE ONLY metas
    ADD CONSTRAINT metas_widget_id_foreign FOREIGN KEY (widget_id) REFERENCES widgets(id) ON DELETE SET NULL;

ALTER TABLE ONLY patch_installs
    ADD CONSTRAINT patch_installs_installed_by_foreign FOREIGN KEY (installed_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY patch_installs
    ADD CONSTRAINT patch_installs_rolled_back_by_foreign FOREIGN KEY (rolled_back_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY patch_metas
    ADD CONSTRAINT patch_metas_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY patch_metas
    ADD CONSTRAINT patch_metas_patch_id_foreign FOREIGN KEY (patch_id) REFERENCES patches(id) ON DELETE CASCADE;

ALTER TABLE ONLY patches
    ADD CONSTRAINT patches_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY patches
    ADD CONSTRAINT patches_released_by_foreign FOREIGN KEY (released_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY payments
    ADD CONSTRAINT payments_company_id_foreign FOREIGN KEY (company_id) REFERENCES companies(id);

ALTER TABLE ONLY payments
    ADD CONSTRAINT payments_contract_step_id_foreign FOREIGN KEY (contract_step_id) REFERENCES contract_steps(id);

ALTER TABLE ONLY payments
    ADD CONSTRAINT payments_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id);

ALTER TABLE ONLY pm_tasks
    ADD CONSTRAINT pm_tasks_project_id_foreign FOREIGN KEY (project_id) REFERENCES pm_projects(id);

ALTER TABLE ONLY proc_items
    ADD CONSTRAINT proc_items_category_id_foreign FOREIGN KEY (category_id) REFERENCES proc_item_categories(id) ON DELETE SET NULL;

ALTER TABLE ONLY proc_order_line_deliveries
    ADD CONSTRAINT proc_order_line_deliveries_order_line_id_foreign FOREIGN KEY (order_line_id) REFERENCES proc_purchase_order_lines(id) ON DELETE CASCADE;

ALTER TABLE ONLY proc_purchase_order_lines
    ADD CONSTRAINT proc_purchase_order_lines_item_id_foreign FOREIGN KEY (item_id) REFERENCES proc_items(id);

ALTER TABLE ONLY proc_purchase_order_lines
    ADD CONSTRAINT proc_purchase_order_lines_purchase_order_id_foreign FOREIGN KEY (purchase_order_id) REFERENCES proc_purchase_orders(id) ON DELETE CASCADE;

ALTER TABLE ONLY proc_purchase_orders
    ADD CONSTRAINT proc_purchase_orders_status_id_foreign FOREIGN KEY (status_id) REFERENCES wfm_status(id) ON DELETE SET NULL;

ALTER TABLE ONLY proc_purchase_orders
    ADD CONSTRAINT proc_purchase_orders_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES proc_suppliers(id);

ALTER TABLE ONLY proc_purchase_requests
    ADD CONSTRAINT proc_purchase_requests_item_id_foreign FOREIGN KEY (item_id) REFERENCES proc_items(id);

ALTER TABLE ONLY proc_supplier_terms
    ADD CONSTRAINT proc_supplier_terms_supplier_id_foreign FOREIGN KEY (supplier_id) REFERENCES proc_suppliers(id) ON DELETE CASCADE;

ALTER TABLE ONLY proc_suppliers
    ADD CONSTRAINT proc_suppliers_supplier_type_id_foreign FOREIGN KEY (supplier_type_id) REFERENCES proc_supplier_types(id) ON DELETE SET NULL;

ALTER TABLE ONLY ratings
    ADD CONSTRAINT ratings_contract_id_foreign FOREIGN KEY (contract_id) REFERENCES contracts(id) ON DELETE CASCADE;

ALTER TABLE ONLY ratings
    ADD CONSTRAINT ratings_rated_company_id_foreign FOREIGN KEY (rated_company_id) REFERENCES companies(id);

ALTER TABLE ONLY ratings
    ADD CONSTRAINT ratings_rated_user_id_foreign FOREIGN KEY (rated_user_id) REFERENCES users(id);

ALTER TABLE ONLY ratings
    ADD CONSTRAINT ratings_rater_user_id_foreign FOREIGN KEY (rater_user_id) REFERENCES users(id);

ALTER TABLE ONLY record_log
    ADD CONSTRAINT record_log_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE SET NULL;

ALTER TABLE ONLY record_log
    ADD CONSTRAINT record_log_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY representation_requests
    ADD CONSTRAINT representation_requests_company_id_foreign FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE CASCADE;

ALTER TABLE ONLY representation_requests
    ADD CONSTRAINT representation_requests_content_id_foreign FOREIGN KEY (content_id) REFERENCES contents(id) ON DELETE SET NULL;

ALTER TABLE ONLY representation_requests
    ADD CONSTRAINT representation_requests_decided_by_foreign FOREIGN KEY (decided_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY representation_requests
    ADD CONSTRAINT representation_requests_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

ALTER TABLE ONLY role_log
    ADD CONSTRAINT role_log_role_id_foreign FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE;

ALTER TABLE ONLY role_log
    ADD CONSTRAINT role_log_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY site_domains
    ADD CONSTRAINT site_domains_site_meta_id_foreign FOREIGN KEY (site_meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY site_releases
    ADD CONSTRAINT site_releases_page_meta_id_foreign FOREIGN KEY (page_meta_id) REFERENCES metas(id) ON DELETE SET NULL;

ALTER TABLE ONLY site_releases
    ADD CONSTRAINT site_releases_param_id_foreign FOREIGN KEY (param_id) REFERENCES meta_params(id) ON DELETE SET NULL;

ALTER TABLE ONLY site_releases
    ADD CONSTRAINT site_releases_published_by_foreign FOREIGN KEY (published_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY site_releases
    ADD CONSTRAINT site_releases_restored_from_id_foreign FOREIGN KEY (restored_from_id) REFERENCES site_releases(id) ON DELETE SET NULL;

ALTER TABLE ONLY site_releases
    ADD CONSTRAINT site_releases_site_meta_id_foreign FOREIGN KEY (site_meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY site_visits
    ADD CONSTRAINT site_visits_site_meta_id_foreign FOREIGN KEY (site_meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY social_accounts
    ADD CONSTRAINT social_accounts_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

ALTER TABLE ONLY tags
    ADD CONSTRAINT tags_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY tender_bidder_items
    ADD CONSTRAINT tender_bidder_items_bidder_id_foreign FOREIGN KEY (bidder_id) REFERENCES tender_bidders(id) ON DELETE CASCADE;

ALTER TABLE ONLY tender_bidder_items
    ADD CONSTRAINT tender_bidder_items_item_id_foreign FOREIGN KEY (item_id) REFERENCES tender_items(id) ON DELETE CASCADE;

ALTER TABLE ONLY tender_bidder_items
    ADD CONSTRAINT tender_bidder_items_tender_id_foreign FOREIGN KEY (tender_id) REFERENCES tenders(id) ON DELETE CASCADE;

ALTER TABLE ONLY tender_bidder_kpis
    ADD CONSTRAINT tender_bidder_kpis_bidder_id_foreign FOREIGN KEY (bidder_id) REFERENCES tender_bidders(id) ON DELETE CASCADE;

ALTER TABLE ONLY tender_bidder_kpis
    ADD CONSTRAINT tender_bidder_kpis_kpi_id_foreign FOREIGN KEY (kpi_id) REFERENCES tender_kpis(id) ON DELETE CASCADE;

ALTER TABLE ONLY tender_bidder_kpis
    ADD CONSTRAINT tender_bidder_kpis_tender_id_foreign FOREIGN KEY (tender_id) REFERENCES tenders(id) ON DELETE CASCADE;

ALTER TABLE ONLY tender_bidders
    ADD CONSTRAINT tender_bidders_tender_id_foreign FOREIGN KEY (tender_id) REFERENCES tenders(id) ON DELETE CASCADE;

ALTER TABLE ONLY tender_items
    ADD CONSTRAINT tender_items_tender_id_foreign FOREIGN KEY (tender_id) REFERENCES tenders(id) ON DELETE CASCADE;

ALTER TABLE ONLY tender_kpis
    ADD CONSTRAINT tender_kpis_tender_id_foreign FOREIGN KEY (tender_id) REFERENCES tenders(id) ON DELETE CASCADE;

ALTER TABLE ONLY translations
    ADD CONSTRAINT translations_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY user_integrations
    ADD CONSTRAINT user_integrations_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

ALTER TABLE ONLY user_notifications
    ADD CONSTRAINT user_notifications_notification_meta_id_foreign FOREIGN KEY (notification_meta_id) REFERENCES metas(id) ON DELETE SET NULL;

ALTER TABLE ONLY user_notifications
    ADD CONSTRAINT user_notifications_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

ALTER TABLE ONLY user_roles
    ADD CONSTRAINT user_roles_role_id_foreign FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE;

ALTER TABLE ONLY user_roles
    ADD CONSTRAINT user_roles_user_id_foreign FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

ALTER TABLE ONLY users
    ADD CONSTRAINT users_theme_meta_id_foreign FOREIGN KEY (theme_meta_id) REFERENCES metas(id) ON DELETE SET NULL;

ALTER TABLE ONLY wfm_status_log
    ADD CONSTRAINT wfm_status_log_created_by_foreign FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE ONLY wfm_status_log
    ADD CONSTRAINT wfm_status_log_prev_status_id_foreign FOREIGN KEY (prev_status_id) REFERENCES wfm_status(id) ON DELETE RESTRICT;

ALTER TABLE ONLY wfm_status_log
    ADD CONSTRAINT wfm_status_log_status_id_foreign FOREIGN KEY (status_id) REFERENCES wfm_status(id) ON DELETE RESTRICT;

ALTER TABLE ONLY wfm_status_log
    ADD CONSTRAINT wfm_status_log_workflow_meta_id_foreign FOREIGN KEY (workflow_meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY wfm_status
    ADD CONSTRAINT wfm_status_meta_id_foreign FOREIGN KEY (meta_id) REFERENCES metas(id) ON DELETE SET NULL;

ALTER TABLE ONLY wfm_status_permissions
    ADD CONSTRAINT wfm_status_permissions_role_id_foreign FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE;

ALTER TABLE ONLY wfm_status_permissions
    ADD CONSTRAINT wfm_status_permissions_status_id_foreign FOREIGN KEY (status_id) REFERENCES wfm_status(id) ON DELETE CASCADE;

ALTER TABLE ONLY wfm_status
    ADD CONSTRAINT wfm_status_workflow_meta_id_foreign FOREIGN KEY (workflow_meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY wfm_transition
    ADD CONSTRAINT wfm_transition_next_id_foreign FOREIGN KEY (next_id) REFERENCES wfm_transition(id) ON DELETE SET NULL;

ALTER TABLE ONLY wfm_transition
    ADD CONSTRAINT wfm_transition_next_status_id_foreign FOREIGN KEY (next_status_id) REFERENCES wfm_status(id) ON DELETE CASCADE;

ALTER TABLE ONLY wfm_transition
    ADD CONSTRAINT wfm_transition_prev_id_foreign FOREIGN KEY (prev_id) REFERENCES wfm_transition(id) ON DELETE SET NULL;

ALTER TABLE ONLY wfm_transition
    ADD CONSTRAINT wfm_transition_prev_status_id_foreign FOREIGN KEY (prev_status_id) REFERENCES wfm_status(id) ON DELETE CASCADE;

ALTER TABLE ONLY wfm_transition_roles
    ADD CONSTRAINT wfm_transition_roles_role_id_foreign FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE CASCADE;

ALTER TABLE ONLY wfm_transition_roles
    ADD CONSTRAINT wfm_transition_roles_transition_id_foreign FOREIGN KEY (transition_id) REFERENCES wfm_transition(id) ON DELETE CASCADE;

ALTER TABLE ONLY wfm_transition
    ADD CONSTRAINT wfm_transition_source_id_foreign FOREIGN KEY (source_id) REFERENCES metas(id) ON DELETE SET NULL;

ALTER TABLE ONLY wfm_transition
    ADD CONSTRAINT wfm_transition_workflow_meta_id_foreign FOREIGN KEY (workflow_meta_id) REFERENCES metas(id) ON DELETE CASCADE;

ALTER TABLE ONLY widgets
    ADD CONSTRAINT widgets_template_meta_id_foreign FOREIGN KEY (template_meta_id) REFERENCES metas(id) ON DELETE SET NULL;

