SELECT * from request_logs_202407 where
status_code != 200
and created_at < '2024-07-30 15:02:00:00'
order by id desc limit 100;

-- SELECT * from request_logs_202407 WHERE url = '' ORDER BY created_at DESC limit 100;
-- SELECT * from request_logs_202406 WHERE status_code = 403 and user_id = 35 ORDER BY created_at DESC limit 100;
