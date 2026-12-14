-- One source of truth for dashboard and scheduled scoring. Scores are inactivity
-- indices, not model probabilities. Cutoffs use calendar months, not fixed days.
SELECT scored.*,
    CASE risk_label
        WHEN 'low' THEN LEAST(39,FLOOR(days_inactive / GREATEST(DATEDIFF(as_of,DATE_SUB(as_of,INTERVAL 6 MONTH)),1)*40)) / 100
        WHEN 'medium' THEN LEAST(70,40+FLOOR(
            (days_inactive-DATEDIFF(as_of,DATE_SUB(as_of,INTERVAL 6 MONTH))) /
            GREATEST(DATEDIFF(DATE_SUB(as_of,INTERVAL 6 MONTH),DATE_SUB(as_of,INTERVAL 1 YEAR)),1)*30)) / 100
        ELSE LEAST(100,71+FLOOR(
            GREATEST(days_inactive-DATEDIFF(as_of,DATE_SUB(as_of,INTERVAL 1 YEAR)),0)/365*29)) / 100
    END AS churn_score
FROM (
    SELECT activity.*,
        GREATEST(DATEDIFF(as_of,last_activity),0) AS days_inactive,
        CASE
            WHEN last_activity > DATE_SUB(as_of,INTERVAL 6 MONTH) THEN 'low'
            WHEN last_activity >= DATE_SUB(as_of,INTERVAL 1 YEAR) THEN 'medium'
            ELSE 'high'
        END AS risk_label
    FROM (
        SELECT u.id,u.name,u.email,clock.as_of,
            LEAST(clock.as_of,GREATEST(u.created_at,
                COALESCE(u.last_login_at,u.created_at),
                COALESCE(u.last_activity_at,u.created_at),
                COALESCE(p.last_request,u.created_at),
                COALESCE(p.last_collection,u.created_at),
                COALESCE(o.last_order,u.created_at),
                COALESCE(o.last_delivery,u.created_at))) AS last_activity
        FROM users u
        CROSS JOIN (SELECT CAST(? AS DATETIME) AS as_of) clock
        LEFT JOIN (
            SELECT user_id,MAX(created_at) AS last_request,
                MAX(CASE WHEN status='completed' THEN completed_at END) AS last_collection
            FROM pickups WHERE COALESCE(task_type,'pickup') <> 'delivery' GROUP BY user_id
        ) p ON p.user_id=u.id
        LEFT JOIN (
            SELECT user_id,MAX(created_at) AS last_order,
                MAX(CASE WHEN status='delivered' THEN delivered_at END) AS last_delivery
            FROM orders GROUP BY user_id
        ) o ON o.user_id=u.id
        WHERE u.role='user'
    ) activity
) scored
ORDER BY FIELD(risk_label,'high','medium','low'), last_activity ASC,id ASC
