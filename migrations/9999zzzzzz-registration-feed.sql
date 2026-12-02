-- Read-only feed configuration. No observer, checkout change or activation.
INSERT IGNORE INTO core_config_data(scope,scope_id,path,value) VALUES
 ('default',0,'mmd/tms_registration/feed_enabled','0');
