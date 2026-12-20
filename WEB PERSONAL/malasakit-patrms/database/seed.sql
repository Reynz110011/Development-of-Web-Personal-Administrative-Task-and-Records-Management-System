USE malasakit_patrms;

INSERT IGNORE INTO mf_roles (role_name, description) VALUES
('System Administrator','Manages user accounts, access permissions and masterfiles (Authorized ICT Personnel).'),
('Administrative Staff','Records, updates, searches, tracks, routes and archives documents; prepares reports.'),
('Cluster/Unit Head','Reviews documents, provides comments or initials, monitors progress.'),
('Approving Authority','Regional Director / Assistant Regional Director; reviews and approves documents.'),
('Records Personnel','Records Section; manages official recording and release of approved documents.');

INSERT IGNORE INTO mf_offices (office_code, office_name, office_type) VALUES
('HFDC','Health Facility Development Cluster','Internal'),
('MPU','Malasakit Program Unit','Internal'),
('RD','Office of the Regional Director','Internal'),
('ARD','Office of the Assistant Regional Director','Internal'),
('RECORDS','Records Section','Internal'),
('ICT','ICT Cluster/Unit','Internal');

-- Default login: admin / ChangeMe@2026   (change it once the change-password step exists)
INSERT IGNORE INTO mf_users (full_name, position_title, username, password_hash, role_id, office_id) VALUES
('System Administrator','Authorized ICT Personnel','admin','$2y$10$E18xCSzCxRMDXR8u4qbrO.5kr64tIEyk2jEX2s6ItGzqLPG5PR0Xu',
 (SELECT role_id FROM mf_roles WHERE role_name='System Administrator'),
 (SELECT office_id FROM mf_offices WHERE office_code='ICT'));

-- Development-only role test accounts. All use: ChangeMe@2026
INSERT IGNORE INTO mf_users (full_name, position_title, username, password_hash, role_id, office_id) VALUES
('Administrative Staff','Administrative Assistant III','staff','$2y$10$E18xCSzCxRMDXR8u4qbrO.5kr64tIEyk2jEX2s6ItGzqLPG5PR0Xu',
 (SELECT role_id FROM mf_roles WHERE role_name='Administrative Staff'),
 (SELECT office_id FROM mf_offices WHERE office_code='MPU')),
('Cluster Unit Head','Cluster / Unit Head','unithead','$2y$10$E18xCSzCxRMDXR8u4qbrO.5kr64tIEyk2jEX2s6ItGzqLPG5PR0Xu',
 (SELECT role_id FROM mf_roles WHERE role_name='Cluster/Unit Head'),
 (SELECT office_id FROM mf_offices WHERE office_code='HFDC')),
('Approving Authority','Regional Director','authority','$2y$10$E18xCSzCxRMDXR8u4qbrO.5kr64tIEyk2jEX2s6ItGzqLPG5PR0Xu',
 (SELECT role_id FROM mf_roles WHERE role_name='Approving Authority'),
 (SELECT office_id FROM mf_offices WHERE office_code='RD')),
('Records Personnel','Records Section Personnel','records','$2y$10$E18xCSzCxRMDXR8u4qbrO.5kr64tIEyk2jEX2s6ItGzqLPG5PR0Xu',
 (SELECT role_id FROM mf_roles WHERE role_name='Records Personnel'),
 (SELECT office_id FROM mf_offices WHERE office_code='RECORDS'));

-- Approved masterfile seed values
INSERT IGNORE INTO mf_document_types (name, description) VALUES
('Advisory','Official advisory or notice'),
('Memorandum','Internal or external memorandum'),
('Letter of Invitation','Invitation letter'),
('CART Reply','CART-related reply'),
('888','Telephone or 888 hotline request'),
('Notice of Invitation','Formal notice of invitation'),
('Memorandum of Agreement','MOA or agreement document'),
('Request for Medical Assistance','Patient medical assistance request'),
('Letter Reply','Official letter response'),
('Monitoring and Evaluation','M&E document'),
('Narrative Report','Narrative accomplishment report'),
('Minutes of Meeting','Minutes or meeting record'),
('Regional Personnel Order','Regional personnel order'),
('Endorsement Letter','Official endorsement letter');

INSERT IGNORE INTO mf_statuses (name, description) VALUES
('Received','Document has been received'),
('Drafting','Document is being prepared'),
('For Review','Document is with the Cluster/Unit Head'),
('For Approval','Document is with the Approving Authority'),
('Approved','Document has been approved'),
('Released','Document has been officially released'),
('Archived','Document has been archived');

INSERT IGNORE INTO mf_priorities (name, description) VALUES
('Low','Low priority'),
('Medium','Normal priority'),
('High','High priority'),
('Critical','Immediate attention required');

INSERT IGNORE INTO mf_report_types (name, reporting_period, description) VALUES
('Monthly Program Accomplishment Report','Monthly','Monthly program accomplishment summary'),
('Patient Assistance Data Report','Monthly','Patient assistance monitoring summary'),
('Health Facility Compliance Report','Quarterly','Health facility compliance and M&E summary'),
('M&E Findings Report','Quarterly','M&E findings and corrective actions'),
('Required Documentary Submission Status','Monthly','Status of required reports and documentary submissions'),
('Annual Accomplishment Report','Annual','Annual program accomplishment summary');

INSERT IGNORE INTO mf_archive_locations (name, description) VALUES
('Physical Records Cabinet','Physical archive cabinet'),
('Records Section File Room','Official Records Section file room'),
('Electronic Records Folder','Approved electronic archive folder');