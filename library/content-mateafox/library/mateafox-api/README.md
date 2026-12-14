# mateafox-api

This is official Mateafox Api for Mateafox

## Authentication limits

Registration and all three login routes share a per-IP budget of 20 failed
requests in 15 minutes per server process. Successful responses release their
slot. A blocked request returns HTTP 429 with a Retry-After header.

Express trusts loopback proxies by default. If a reverse proxy runs elsewhere,
set TRUSTED_PROXIES to its IP address or a comma-separated list of trusted
proxy CIDRs. The edge proxy must overwrite forwarded client addresses.
