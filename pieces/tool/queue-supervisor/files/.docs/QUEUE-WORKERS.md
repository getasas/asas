# Queue workers: {{PROJECT}}

How the queue workers of this API are kept running on a server with supervisor. The worker definitions are in `backend/supervisor/queue-worker.conf` (on the server: `supervisor/queue-worker.conf` in the app folder).

Workers run the code that was loaded when they started. A deploy must run `php artisan queue:restart`: each worker exits after its current job and supervisor starts it again on the new code.

## The two programs

| Program | Queue | Log |
|---|---|---|
| `{{PROJECT}}-worker` | default | `storage/logs/worker.log` |
| `{{PROJECT}}-worker-notifications` | `notifications` | `storage/logs/worker-notifications.log` |

Remove the second program when the project sends nothing on the `notifications` queue. To run more workers on a queue, raise `numprocs`.

`stopwaitsecs=3600` gives a running job up to one hour to finish before supervisor kills it. Keep it at least as long as the longest job.

## First setup

On the server, once:

1. Install supervisor (Debian or Ubuntu: `sudo apt-get install supervisor`).
2. Open `supervisor/queue-worker.conf` and set, in both programs: the app folder (in `command`, `directory` and `stdout_logfile`), `user` (the user that owns the app files) and the PHP path when `php` is not PHP 8.4.
3. Link it: `sudo ln -s /path/to/app/supervisor/queue-worker.conf /etc/supervisor/conf.d/{{PROJECT}}-worker.conf`
4. Load it: `sudo supervisorctl reread && sudo supervisorctl update`
5. Check: `sudo supervisorctl status` shows both programs `RUNNING`.

The app must use a real queue: `QUEUE_CONNECTION=database` or `redis` in the server's environment file, not `sync`.

## After a change to the file

```
sudo supervisorctl reread
sudo supervisorctl update
```

## Day to day

| Need | Command |
|---|---|
| Are the workers alive? | `sudo supervisorctl status` |
| Restart them now | `sudo supervisorctl restart all` (it waits for the current jobs) |
| After a deploy | `php artisan queue:restart` in the app folder |
| Failed jobs | `php artisan queue:failed`, then `php artisan queue:retry <id>` |
| Worker output | the two log files in `storage/logs/` |

## Not verified

This config was never run on a server. Check step 5 on the first server and correct this file with what you find.
