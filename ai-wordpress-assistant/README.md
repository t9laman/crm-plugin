# AI WordPress Assistant

See [`readme.txt`](readme.txt) for installation, configuration, safety model, testing, privacy, supported integrations, troubleshooting, and FAQ.

## Safety model
AI only receives the minimal command context required for an administrator-requested analysis. It cannot run PHP, SQL, shell, JavaScript, or filesystem operations. All remediation is selected from an internal allowlist, receives a restore record, and is followed by database, homepage, and REST availability verification. High-risk actions are never automated.
