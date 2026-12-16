# Queue workers: {{PROJECT}}

How the queue workers of this API are kept running on a server. The app's worker definitions are in `backend/ecosystem.yml`.

Workers run the code that was loaded when they started. A deploy runs `queue:restart`, which makes them exit after the current job; the process manager starts them again on the new code.

## Option A: pm2

Uses `ecosystem.yml`; the deploy script runs `pm2 reload ecosystem.yml` when pm2 and the file are present.

```
pm2 start ecosystem.yml
pm2 save
pm2 startup        # follow the printed command so workers survive a reboot
```

## Option B: supervisor

`/etc/supervisor/conf.d/{{PROJECT}}-worker.conf`:

```
[program:{{PROJECT}}-worker]
command=php /path/to/app/artisan queue:work --tries=5 --sleep=1 --max-time=3600
directory=/path/to/app
user=deploy-user
autostart=true
autorestart=true
stopwaitsecs=3600
stdout_logfile=/path/to/app/storage/logs/worker.log
redirect_stderr=true
```

Add a second program with `--queue=notifications` if `ecosystem.yml` has one. Then `supervisorctl reread && supervisorctl update`.

## Check

`pm2 status` or `supervisorctl status` shows the workers alive after a deploy.
