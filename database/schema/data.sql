
INSERT INTO meta_types VALUES
	(4, 'app', 'App', true, 'An application with a menu that links to its screens.', NULL),
	(5, 'datagrid', 'Data grid', true, 'A table of records with columns, sorting and filters.', NULL),
	(6, 'form', 'Form', true, 'Fields for creating or editing one record.', NULL),
	(7, 'calendar', 'Calendar', true, 'Records shown as events on a calendar.', NULL),
	(8, 'gantt', 'Gantt chart', true, 'Records shown as bars on a timeline, like project tasks.', NULL),
	(9, 'map', 'Map', true, 'Records shown as pins on a map.', NULL),
	(10, 'tabs', 'Tabs', true, 'Several screens grouped under tabs.', NULL),
	(11, 'get', 'Get', true, 'A query that decides the values a form opens with.', NULL),
	(12, 'workflow', 'Workflow', true, 'Statuses and the moves between them, for the records of a table.', NULL),
	(13, 'dashboard', 'Dashboard', true, 'A layout of charts, each placed and sized on a grid.', NULL),
	(14, 'chart', 'Chart', true, 'Numbers from a table or query, drawn as a chart or a single figure.', NULL),
	(15, 'statement', 'Statement', true, 'Records grouped by columns, with subtotals and a grand total, to print or export.', NULL),
	(16, 'report', 'Report', true, 'A printable document for one record, such as a purchase order.', NULL),
	(17, 'excel_import', 'Excel import', true, 'Loads the rows of an Excel file into a table, each column mapped and checked by a row.', NULL),
	(18, 'page', 'Page', true, 'A page built from widgets: headings, text, images, buttons, charts and grids.', NULL),
	(19, 'widget', 'Widget', true, 'One widget from the library, with its settings, placed on pages.', NULL),
	(20, 'notification', 'Notification', true, 'A message sent to people when records are added, changed or move to a status.', NULL),
	(21, 'widget_template', 'Widget template', true, 'The parts of a composite widget, laid out like a page.', NULL),
	(22, 'widget_def', 'Widget settings', true, 'A library widget''s settings, one param each.', NULL),
	(23, 'workspace', 'Workspace', true, 'One record and everything about it, such as a tender with its items, bidders and evaluation.', NULL),
	(24, 'stage_query', 'Stage query', true, 'SQL that changes data (INSERT, UPDATE, DELETE) with named parameters, run by hand, after a form saves or on a schedule.', NULL),
	(25, 'query', 'Query', true, 'A SELECT drawn by dragging tables and views, joining them and picking columns, filters, groups and order; grids and other queries read it.', NULL),
	(26, 'theme', 'Theme', true, 'How the app looks: brand colour, greys, corners, font and size, in light and dark. Users pick one; one is the default, and an app can have its own.', NULL),
	(27, 'matrix', 'Matrix', true, 'A value for each pair of records from two grids, such as each bidder’s price for each item.', NULL),
	(1, 'website', 'Website', true, 'A public website: pages from the page builder with addresses, a menu, its own domains, publishing and visit counts.', NULL),
	(29, 'screen', 'Screen', true, 'A built-in screen of the system, such as market contracts, placed in an app’s menu like any other meta.', NULL),
	(2, 'structure', 'Structure', true, 'A database table: its params are the columns. Apply to database creates the table, then adds and changes columns.', NULL),
	(3, 'menu_style', 'Menu style', true, 'A look for an app’s side menu: background, edge, corners, gap, width and items. Made once, picked by any app.', NULL),
	(31, 'project', 'Project', true, 'A set of metas worked on together, in folders: its params map the metas to it. Opened in the project manager.', NULL),
	(34, 'chart_column', 'Columns', true, 'A chart drawn as Columns.', 14),
	(35, 'chart_bar', 'Bars', true, 'A chart drawn as Bars.', 14),
	(36, 'chart_line', 'Line', true, 'A chart drawn as Line.', 14),
	(37, 'chart_area', 'Area', true, 'A chart drawn as Area.', 14),
	(38, 'chart_pie', 'Pie', true, 'A chart drawn as Pie.', 14),
	(39, 'chart_donut', 'Donut', true, 'A chart drawn as Donut.', 14),
	(40, 'chart_kpi', 'Figure', true, 'A chart drawn as Figure.', 14),
	(41, 'chart_table', 'Table', true, 'A chart drawn as Table.', 14),
	(42, 'excel_import_insert', 'Add rows', true, NULL, 17),
	(43, 'excel_import_update', 'Update rows', true, NULL, 17),
	(44, 'excel_import_upsert', 'Add or update rows', true, NULL, 17);

INSERT INTO metas VALUES
	(11, 'screen_metas_home', 'Home', NULL, true, NULL, NULL, NULL, 'What you worked on lately, starred and shared with you.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/metas/home', NULL, NULL, NULL),
	(12, 'screen_starred_metas', 'Starred', NULL, true, NULL, NULL, NULL, 'Metas you starred.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/metas/starred', NULL, NULL, NULL),
	(1, 'meta_studio_app', 'Meta studio', NULL, true, NULL, NULL, NULL, 'Build apps: your metas, starred, recent, shared with you and deleted.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 4, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
	(2, 'screen_metas', 'Metas', NULL, true, NULL, NULL, NULL, 'Apps, grids, forms and every other meta.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/metas', NULL, NULL, NULL),
	(3, 'screen_widgets', 'Widget library', NULL, true, NULL, NULL, NULL, 'Widgets pages are built from.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/widgets', NULL, NULL, NULL),
	(4, 'screen_sites', 'Websites', NULL, true, NULL, NULL, NULL, 'Websites, their pages and releases.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/sites', NULL, NULL, NULL),
	(5, 'screen_schedules', 'Schedules', NULL, true, NULL, NULL, NULL, 'Forms and queries run on a schedule.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/schedules', NULL, NULL, NULL),
	(6, 'screen_patches', 'Patches', NULL, true, NULL, NULL, NULL, 'Releases of metas and their installs.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/patches', NULL, NULL, NULL),
	(7, 'screen_session_values', 'Session values', NULL, true, NULL, NULL, NULL, 'Values read for each user at login.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/session-values', NULL, NULL, NULL),
	(8, 'users_app', 'User management', NULL, true, NULL, NULL, NULL, 'People, roles, permissions, workflows, invite codes and languages.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 4, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
	(9, 'screen_users', 'People', NULL, true, NULL, NULL, NULL, 'Everyone in this customer, and their roles.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/admin', NULL, NULL, NULL),
	(10, 'screen_deleted_metas', 'Deleted metas', NULL, true, NULL, NULL, NULL, 'Deleted metas, to restore or delete for good.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/metas/deleted', NULL, NULL, NULL),
	(13, 'screen_recent_metas', 'Recent', NULL, true, NULL, NULL, NULL, 'Metas you opened lately.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/metas/recent', NULL, NULL, NULL),
	(14, 'screen_shared_metas', 'Shared with me', NULL, true, NULL, NULL, NULL, 'Metas others shared with you.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/metas/shared', NULL, NULL, NULL),
	(15, 'platform_app', 'Platform management', NULL, true, NULL, NULL, NULL, 'Widgets, schedules, patches and session values.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 4, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
	(16, 'website_app', 'Website management', NULL, true, NULL, NULL, NULL, 'Websites, their releases, domains, form messages and visits.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 4, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL),
	(17, 'screen_sites_overview', 'Overview', NULL, true, NULL, NULL, NULL, 'Every website at a glance.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/sites/overview', NULL, NULL, NULL),
	(18, 'screen_site_releases', 'Releases & schedule', NULL, true, NULL, NULL, NULL, 'What went out on every site and what is about to.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/sites/releases', NULL, NULL, NULL),
	(19, 'screen_site_domains', 'Domains', NULL, true, NULL, NULL, NULL, 'The addresses every site answers at.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/sites/domains', NULL, NULL, NULL),
	(20, 'screen_site_messages', 'Form messages', NULL, true, NULL, NULL, NULL, 'What visitors sent through the sites'' forms.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/sites/messages', NULL, NULL, NULL),
	(21, 'screen_site_visits', 'Visits', NULL, true, NULL, NULL, NULL, 'Page views across the sites.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/sites/visits', NULL, NULL, NULL),
	(22, 'screen_roles', 'Roles', NULL, true, NULL, NULL, NULL, 'Roles, their features and who has them.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/admin/roles', NULL, NULL, NULL),
	(23, 'screen_invites', 'Invite codes', NULL, true, NULL, NULL, NULL, 'Codes that let people join with chosen roles.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/admin/invites', NULL, NULL, NULL),
	(24, 'screen_languages', 'Languages', NULL, true, NULL, NULL, NULL, 'The languages screens can be shown in.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/admin/languages', NULL, NULL, NULL),
	(25, 'screen_user_roles', 'User roles', NULL, true, NULL, NULL, NULL, 'Who has which role.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/admin/user-roles', NULL, NULL, NULL),
	(26, 'screen_meta_permissions', 'Meta permissions', NULL, true, NULL, NULL, NULL, 'What each role may do on each meta.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/admin/meta-permissions', NULL, NULL, NULL),
	(27, 'screen_status_permissions', 'Status permissions', NULL, true, NULL, NULL, NULL, 'Which roles may move records into each status, and see them.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/admin/status-permissions', NULL, NULL, NULL),
	(28, 'screen_workflows', 'Workflows', NULL, true, NULL, NULL, NULL, 'Workflows, their statuses, moves, grids and who may use them.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/admin/workflows', NULL, NULL, NULL),
	(29, 'screen_integrations', 'Integrations', NULL, true, NULL, NULL, NULL, 'Telegram, Slack, your own SMS and email senders, and other outside services.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/admin/integrations', NULL, NULL, NULL),
	(30, 'screen_bank', 'Bank', NULL, true, NULL, NULL, NULL, 'Bank statements read from your banks, and incoming money matched to records.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/admin/bank', NULL, NULL, NULL),
	(31, 'screen_exchange_rates', 'Exchange rates', NULL, true, NULL, NULL, NULL, 'Mongolbank exchange rates, read every day, and rates typed by hand.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 29, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, '/admin/exchange-rates', NULL, NULL, NULL),
	(32, 'integrations_app', 'Integrations', NULL, true, NULL, NULL, NULL, 'Outside services, bank statements and exchange rates.', NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', 4, NULL, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, false, false, NULL, NULL, NULL, NULL, NULL, NULL, NULL);

INSERT INTO proc_item_categories VALUES
	(1, 'SERVICE', 'Services', true, false, false, 'hour', NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56'),
	(2, 'JOB', 'Jobs', true, false, true, 'job', NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56'),
	(3, 'ASSET', 'Fixed assets', false, true, false, 'pcs', NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56');

INSERT INTO crm_customer_types VALUES
	(1, 'customer', 'Customer', false, true, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56'),
	(2, 'supplier', 'Supplier', true, true, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56'),
	(3, 'transporter', 'Transporter', false, true, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56'),
	(4, 'employer', 'Employer', false, true, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56'),
	(5, 'partner', 'Partner', false, true, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56');

INSERT INTO market_fees VALUES
	(1, 'posting', 'fixed', 10000.00, '2026-12-26 12:32:56', '2026-12-26 12:32:56'),
	(2, 'bidding', 'fixed', 5000.00, '2026-12-26 12:32:56', '2026-12-26 12:32:56'),
	(3, 'contract', 'percent', 1.00, '2026-12-26 12:32:56', '2026-12-26 12:32:56'),
	(4, 'middleman', 'percent', 2.00, '2026-12-26 12:32:56', '2026-12-26 12:32:56');

INSERT INTO meta_params VALUES
	(9, 1, 'metas_home', 'metas_home', NULL, 'Home', 'string', NULL, NULL, 'home', 1, 11, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(1, 2, 'metas', 'metas', NULL, 'Metas', 'string', NULL, NULL, 'grid', 1, 2, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(10, 3, 'starred_metas', 'starred_metas', NULL, 'Starred', 'string', NULL, NULL, 'star', 1, 12, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(11, 4, 'recent_metas', 'recent_metas', NULL, 'Recent', 'string', NULL, NULL, 'clock', 1, 13, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(12, 5, 'shared_metas', 'shared_metas', NULL, 'Shared with me', 'string', NULL, NULL, 'share', 1, 14, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(8, 6, 'deleted_metas', 'deleted_metas', NULL, 'Deleted metas', 'string', NULL, NULL, 'trash', 1, 10, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(2, 1, 'widgets', 'widgets', NULL, 'Widget library', 'string', NULL, NULL, 'package', 15, 3, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(13, 1, 'sites_overview', 'sites_overview', NULL, 'Overview', 'string', NULL, NULL, 'home', 16, 17, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(14, 2, 'sites', 'sites', NULL, 'Websites', 'string', NULL, NULL, 'globe', 16, 4, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(15, 3, 'site_releases', 'site_releases', NULL, 'Releases & schedule', 'string', NULL, NULL, 'calendar', 16, 18, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(16, 4, 'site_domains', 'site_domains', NULL, 'Domains', 'string', NULL, NULL, 'link', 16, 19, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(17, 5, 'site_messages', 'site_messages', NULL, 'Form messages', 'string', NULL, NULL, 'mail', 16, 20, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(18, 6, 'site_visits', 'site_visits', NULL, 'Visits', 'string', NULL, NULL, 'chart', 16, 21, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(4, 2, 'schedules', 'schedules', NULL, 'Schedules', 'string', NULL, NULL, 'calendar', 15, 5, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(5, 3, 'patches', 'patches', NULL, 'Patches', 'string', NULL, NULL, 'folder', 15, 6, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(6, 4, 'session_values', 'session_values', NULL, 'Session values', 'string', NULL, NULL, 'users', 15, 7, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(7, 1, 'users', 'users', NULL, 'People', 'string', NULL, NULL, 'users', 8, 9, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(22, 2, 'user_roles', 'user_roles', NULL, 'User roles', 'string', NULL, NULL, 'link', 8, 25, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(19, 3, 'roles', 'roles', NULL, 'Roles', 'string', NULL, NULL, 'shield', 8, 22, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(23, 4, 'meta_permissions', 'meta_permissions', NULL, 'Meta permissions', 'string', NULL, NULL, 'grid', 8, 26, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(20, 7, 'invites', 'invites', NULL, 'Invite codes', 'string', NULL, NULL, 'mail', 8, 23, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(21, 8, 'languages', 'languages', NULL, 'Languages', 'string', NULL, NULL, 'globe', 8, 24, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(24, 5, 'status_permissions', 'status_permissions', NULL, 'Status permissions', 'string', NULL, NULL, 'zap', 8, 27, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(25, 6, 'workflows', 'workflows', NULL, 'Workflows', 'string', NULL, NULL, 'share', 8, 28, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(26, 1, 'integrations', 'integrations', NULL, 'Integrations', 'string', NULL, NULL, 'link', 32, 29, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(27, 2, 'bank', 'bank', NULL, 'Bank', 'string', NULL, NULL, 'wallet', 32, 30, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL),
	(28, 3, 'exchange_rates', 'exchange_rates', NULL, 'Exchange rates', 'string', NULL, NULL, 'coins', 32, 31, false, true, false, false, false, false, false, false, NULL, NULL, NULL, NULL, NULL, NULL, '2026-12-26 12:32:56', '2026-12-26 12:32:56', NULL, NULL, NULL, false, false, NULL, NULL);

INSERT INTO roles VALUES
	(1, 'admin', 'Administrator', 'Sees and changes everything, including roles and permissions.', '2026-12-26 12:32:55', '2026-12-26 12:32:55', NULL);

INSERT INTO school_events VALUES
	(1, 'Open morning', '2026-11-14', '09:30 to 12:00', 'Main hall', 'Families thinking of joining', '2026-12-26 12:32:56', '2026-12-26 12:32:56'),
	(2, 'Parent and teacher meetings', '2026-11-26', '16:00 to 19:00', 'Classrooms', 'Current families', '2026-12-26 12:32:56', '2026-12-26 12:32:56'),
	(3, 'Winter concert', '2026-12-17', '18:00 to 19:30', 'Main hall', 'Everyone welcome', '2026-12-26 12:32:56', '2026-12-26 12:32:56'),
	(4, 'Last day of autumn term', '2026-12-18', 'School ends at 13:00', NULL, 'All students', '2026-12-26 12:32:56', '2026-12-26 12:32:56'),
	(5, 'Spring term begins', '2027-01-06', '08:30', NULL, 'All students', '2026-12-26 12:32:56', '2026-12-26 12:32:56'),
	(6, 'Open morning', '2027-01-23', '09:30 to 12:00', 'Main hall', 'Families thinking of joining', '2026-12-26 12:32:56', '2026-12-26 12:32:56'),
	(7, 'Applications close for September 2027', '2027-02-26', NULL, NULL, 'Families applying', '2026-12-26 12:32:56', '2026-12-26 12:32:56');

SELECT pg_catalog.setval('api_webhooks_id_seq', 1, false);

SELECT pg_catalog.setval('autonumbers_id_seq', 1, false);

SELECT pg_catalog.setval('bank_accounts_id_seq', 1, false);

SELECT pg_catalog.setval('bank_match_rules_id_seq', 1, false);

SELECT pg_catalog.setval('bank_transactions_id_seq', 1, false);

SELECT pg_catalog.setval('cal_events_id_seq', 1, false);

SELECT pg_catalog.setval('cal_rooms_id_seq', 1, false);

SELECT pg_catalog.setval('chat_members_id_seq', 1, false);

SELECT pg_catalog.setval('chat_messages_id_seq', 1, false);

SELECT pg_catalog.setval('chat_posts_id_seq', 1, false);

SELECT pg_catalog.setval('chats_id_seq', 1, false);

SELECT pg_catalog.setval('climb_bookings_id_seq', 1, false);

SELECT pg_catalog.setval('climb_busy_hours_id_seq', 1, false);

SELECT pg_catalog.setval('climb_sessions_id_seq', 1, false);

SELECT pg_catalog.setval('cm_alerts_id_seq', 1, false);

SELECT pg_catalog.setval('cm_collaterals_id_seq', 1, false);

SELECT pg_catalog.setval('cm_completion_act_lines_id_seq', 1, false);

SELECT pg_catalog.setval('cm_completion_acts_id_seq', 1, false);

SELECT pg_catalog.setval('cm_contract_lines_id_seq', 1, false);

SELECT pg_catalog.setval('cm_contract_parties_id_seq', 1, false);

SELECT pg_catalog.setval('cm_contract_penalties_id_seq', 1, false);

SELECT pg_catalog.setval('cm_contract_terms_id_seq', 1, false);

SELECT pg_catalog.setval('cm_contract_types_id_seq', 1, false);

SELECT pg_catalog.setval('cm_contracts_id_seq', 1, false);

SELECT pg_catalog.setval('cm_extensions_id_seq', 1, false);

SELECT pg_catalog.setval('cm_fines_id_seq', 1, false);

SELECT pg_catalog.setval('cm_payment_schedules_id_seq', 1, false);

SELECT pg_catalog.setval('cm_payments_id_seq', 1, false);

SELECT pg_catalog.setval('cm_penalty_types_id_seq', 1, false);

SELECT pg_catalog.setval('cm_performance_reviews_id_seq', 1, false);

SELECT pg_catalog.setval('cm_progress_reports_id_seq', 1, false);

SELECT pg_catalog.setval('cm_term_templates_id_seq', 1, false);

SELECT pg_catalog.setval('cm_terminations_id_seq', 1, false);

SELECT pg_catalog.setval('companies_id_seq', 1, false);

SELECT pg_catalog.setval('company_invites_id_seq', 1, false);

SELECT pg_catalog.setval('company_members_id_seq', 1, false);

SELECT pg_catalog.setval('config_id_seq', 1, false);

SELECT pg_catalog.setval('config_user_value_id_seq', 1, false);

SELECT pg_catalog.setval('config_value_id_seq', 1, false);

SELECT pg_catalog.setval('content_map_id_seq', 1, false);

SELECT pg_catalog.setval('contents_id_seq', 1, false);

SELECT pg_catalog.setval('contract_disputes_id_seq', 1, false);

SELECT pg_catalog.setval('contract_events_id_seq', 1, false);

SELECT pg_catalog.setval('contract_items_id_seq', 1, false);

SELECT pg_catalog.setval('contract_signatures_id_seq', 1, false);

SELECT pg_catalog.setval('contract_steps_id_seq', 1, false);

SELECT pg_catalog.setval('contracts_id_seq', 1, false);

SELECT pg_catalog.setval('crm_activities_id_seq', 1, false);

SELECT pg_catalog.setval('crm_addresses_id_seq', 1, false);

SELECT pg_catalog.setval('crm_complaints_id_seq', 1, false);

SELECT pg_catalog.setval('crm_contacts_id_seq', 1, false);

SELECT pg_catalog.setval('crm_customer_categories_id_seq', 1, false);

SELECT pg_catalog.setval('crm_customer_type_dtl_id_seq', 1, false);

SELECT pg_catalog.setval('crm_customer_types_id_seq', 5, true);

SELECT pg_catalog.setval('crm_customers_id_seq', 1, false);

SELECT pg_catalog.setval('crm_feedback_id_seq', 1, false);

SELECT pg_catalog.setval('crm_invoice_lines_id_seq', 1, false);

SELECT pg_catalog.setval('crm_invoices_id_seq', 1, false);

SELECT pg_catalog.setval('crm_lead_conversions_id_seq', 1, false);

SELECT pg_catalog.setval('crm_leads_id_seq', 1, false);

SELECT pg_catalog.setval('crm_opportunities_id_seq', 1, false);

SELECT pg_catalog.setval('crm_payments_id_seq', 1, false);

SELECT pg_catalog.setval('crm_price_list_lines_id_seq', 1, false);

SELECT pg_catalog.setval('crm_price_lists_id_seq', 1, false);

SELECT pg_catalog.setval('crm_quotation_lines_id_seq', 1, false);

SELECT pg_catalog.setval('crm_quotations_id_seq', 1, false);

SELECT pg_catalog.setval('crm_sales_order_lines_id_seq', 1, false);

SELECT pg_catalog.setval('crm_sales_orders_id_seq', 1, false);

SELECT pg_catalog.setval('crm_task_reminders_id_seq', 1, false);

SELECT pg_catalog.setval('crm_tasks_id_seq', 1, false);

SELECT pg_catalog.setval('customer_domains_id_seq', 1, false);

SELECT pg_catalog.setval('customer_invites_id_seq', 1, false);

SELECT pg_catalog.setval('customer_users_id_seq', 1, false);

SELECT pg_catalog.setval('customers_id_seq', 1, false);

SELECT pg_catalog.setval('cx_invoice_lines_id_seq', 1, false);

SELECT pg_catalog.setval('cx_invoices_id_seq', 1, false);

SELECT pg_catalog.setval('cx_service_jobs_id_seq', 1, false);

SELECT pg_catalog.setval('design_imports_id_seq', 1, false);

SELECT pg_catalog.setval('eam_accounts_id_seq', 1, false);

SELECT pg_catalog.setval('eam_asset_transactions_id_seq', 1, false);

SELECT pg_catalog.setval('eam_asset_transfers_id_seq', 1, false);

SELECT pg_catalog.setval('eam_assets_id_seq', 1, false);

SELECT pg_catalog.setval('eam_audit_lines_id_seq', 1, false);

SELECT pg_catalog.setval('eam_audits_id_seq', 1, false);

SELECT pg_catalog.setval('eam_categories_id_seq', 1, false);

SELECT pg_catalog.setval('eam_journal_entries_id_seq', 1, false);

SELECT pg_catalog.setval('eam_locations_id_seq', 1, false);

SELECT pg_catalog.setval('eam_meter_readings_id_seq', 1, false);

SELECT pg_catalog.setval('eam_pm_plans_id_seq', 1, false);

SELECT pg_catalog.setval('eam_posting_rules_id_seq', 1, false);

SELECT pg_catalog.setval('eam_work_order_parts_id_seq', 1, false);

SELECT pg_catalog.setval('eam_work_orders_id_seq', 1, false);

SELECT pg_catalog.setval('ebarimt_receipts_id_seq', 1, false);

SELECT pg_catalog.setval('escrow_entries_id_seq', 1, false);

SELECT pg_catalog.setval('exchange_rates_id_seq', 1, false);

SELECT pg_catalog.setval('failed_jobs_id_seq', 1, false);

SELECT pg_catalog.setval('integrations_id_seq', 1, false);

SELECT pg_catalog.setval('jobs_id_seq', 1, false);

SELECT pg_catalog.setval('languages_id_seq', 1, false);

SELECT pg_catalog.setval('lms_courses_id_seq', 1, false);

SELECT pg_catalog.setval('lms_enrollments_id_seq', 1, false);

SELECT pg_catalog.setval('lms_instructors_id_seq', 1, false);

SELECT pg_catalog.setval('lms_lessons_id_seq', 1, false);

SELECT pg_catalog.setval('lms_sessions_id_seq', 1, false);

SELECT pg_catalog.setval('lms_students_id_seq', 1, false);

SELECT pg_catalog.setval('market_bid_lines_id_seq', 1, false);

SELECT pg_catalog.setval('market_bid_specs_id_seq', 1, false);

SELECT pg_catalog.setval('market_bids_id_seq', 1, false);

SELECT pg_catalog.setval('market_categories_id_seq', 1, false);

SELECT pg_catalog.setval('market_category_follows_id_seq', 1, false);

SELECT pg_catalog.setval('market_category_specs_id_seq', 1, false);

SELECT pg_catalog.setval('market_fees_id_seq', 4, true);

SELECT pg_catalog.setval('market_tender_applications_id_seq', 1, false);

SELECT pg_catalog.setval('market_tender_awards_id_seq', 1, false);

SELECT pg_catalog.setval('market_tender_events_id_seq', 1, false);

SELECT pg_catalog.setval('market_tender_files_id_seq', 1, false);

SELECT pg_catalog.setval('market_tender_items_id_seq', 1, false);

SELECT pg_catalog.setval('market_tender_messages_id_seq', 1, false);

SELECT pg_catalog.setval('market_tender_specs_id_seq', 1, false);

SELECT pg_catalog.setval('market_tenders_id_seq', 1, false);

SELECT pg_catalog.setval('meta_actions_id_seq', 1, false);

SELECT pg_catalog.setval('meta_apps_id_seq', 1, false);

SELECT pg_catalog.setval('meta_calendars_id_seq', 1, false);

SELECT pg_catalog.setval('meta_datagrids_id_seq', 1, false);

SELECT pg_catalog.setval('meta_forms_id_seq', 1, false);

SELECT pg_catalog.setval('meta_meta_map_id_seq', 1, false);

SELECT pg_catalog.setval('meta_notification_map_id_seq', 1, false);

SELECT pg_catalog.setval('meta_param_map_id_seq', 1, false);

SELECT pg_catalog.setval('meta_params_id_seq', 28, true);

SELECT pg_catalog.setval('meta_permissions_id_seq', 1, false);

SELECT pg_catalog.setval('meta_process_behaviour_id_seq', 1, false);

SELECT pg_catalog.setval('meta_process_transition_id_seq', 1, false);

SELECT pg_catalog.setval('meta_process_workflow_id_seq', 1, false);

SELECT pg_catalog.setval('meta_schedules_id_seq', 1, false);

SELECT pg_catalog.setval('meta_shares_id_seq', 1, false);

SELECT pg_catalog.setval('meta_structures_id_seq', 1, false);

SELECT pg_catalog.setval('meta_styles_id_seq', 1, false);

SELECT pg_catalog.setval('meta_tag_map_id_seq', 1, false);

SELECT pg_catalog.setval('meta_types_id_seq', 45, true);

SELECT pg_catalog.setval('meta_versions_id_seq', 1, false);

SELECT pg_catalog.setval('metas_id_seq', 32, true);

SELECT pg_catalog.setval('patch_installs_id_seq', 1, false);

SELECT pg_catalog.setval('patch_metas_id_seq', 1, false);

SELECT pg_catalog.setval('patches_id_seq', 1, false);

SELECT pg_catalog.setval('payment_requests_id_seq', 1, false);

SELECT pg_catalog.setval('payments_id_seq', 1, false);

SELECT pg_catalog.setval('personal_access_tokens_id_seq', 1, false);

SELECT pg_catalog.setval('pm_projects_id_seq', 1, false);

SELECT pg_catalog.setval('pm_tasks_id_seq', 1, false);

SELECT pg_catalog.setval('proc_item_categories_id_seq', 3, true);

SELECT pg_catalog.setval('proc_items_id_seq', 1, false);

SELECT pg_catalog.setval('proc_order_line_deliveries_id_seq', 1, false);

SELECT pg_catalog.setval('proc_purchase_order_lines_id_seq', 1, false);

SELECT pg_catalog.setval('proc_purchase_orders_id_seq', 1, false);

SELECT pg_catalog.setval('proc_purchase_requests_id_seq', 1, false);

SELECT pg_catalog.setval('proc_supplier_terms_id_seq', 1, false);

SELECT pg_catalog.setval('proc_supplier_types_id_seq', 1, false);

SELECT pg_catalog.setval('proc_suppliers_id_seq', 1, false);

SELECT pg_catalog.setval('ratings_id_seq', 1, false);

SELECT pg_catalog.setval('record_log_id_seq', 1, false);

SELECT pg_catalog.setval('representation_requests_id_seq', 1, false);

SELECT pg_catalog.setval('role_log_id_seq', 1, false);

SELECT pg_catalog.setval('roles_id_seq', 1, true);

SELECT pg_catalog.setval('schedules_id_seq', 1, false);

SELECT pg_catalog.setval('school_enquiries_id_seq', 1, false);

SELECT pg_catalog.setval('school_events_id_seq', 7, true);

SELECT pg_catalog.setval('school_visit_requests_id_seq', 1, false);

SELECT pg_catalog.setval('session_values_id_seq', 1, false);

SELECT pg_catalog.setval('sheet_syncs_id_seq', 1, false);

SELECT pg_catalog.setval('site_domains_id_seq', 1, false);

SELECT pg_catalog.setval('site_releases_id_seq', 1, false);

SELECT pg_catalog.setval('site_visits_id_seq', 1, false);

SELECT pg_catalog.setval('sms_messages_id_seq', 1, false);

SELECT pg_catalog.setval('social_accounts_id_seq', 1, false);

SELECT pg_catalog.setval('social_contacts_id_seq', 1, false);

SELECT pg_catalog.setval('tags_id_seq', 1, false);

SELECT pg_catalog.setval('tender_bidder_items_id_seq', 1, false);

SELECT pg_catalog.setval('tender_bidder_kpis_id_seq', 1, false);

SELECT pg_catalog.setval('tender_bidders_id_seq', 1, false);

SELECT pg_catalog.setval('tender_items_id_seq', 1, false);

SELECT pg_catalog.setval('tender_kpis_id_seq', 1, false);

SELECT pg_catalog.setval('tenders_id_seq', 1, false);

SELECT pg_catalog.setval('translations_id_seq', 1, false);

SELECT pg_catalog.setval('user_integrations_id_seq', 1, false);

SELECT pg_catalog.setval('user_notifications_id_seq', 1, false);

SELECT pg_catalog.setval('users_id_seq', 1, false);

SELECT pg_catalog.setval('wand_demo_requests_id_seq', 1, false);

SELECT pg_catalog.setval('web_contact_messages_id_seq', 1, false);

SELECT pg_catalog.setval('wfm_status_id_seq', 1, false);

SELECT pg_catalog.setval('wfm_status_log_id_seq', 1, false);

SELECT pg_catalog.setval('wfm_status_permissions_id_seq', 1, false);

SELECT pg_catalog.setval('wfm_transition_id_seq', 1, false);

SELECT pg_catalog.setval('wfm_transition_roles_id_seq', 1, false);

SELECT pg_catalog.setval('widgets_id_seq', 1, false);

