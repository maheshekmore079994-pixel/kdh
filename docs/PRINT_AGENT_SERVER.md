# Laravel print agent staging integration

This branch implements the proposed v1 protocol on Laravel. It does not alter the Windows project. It is not a deployment authorization.

All three environment flags default to false: PRINT_AGENT_API_ENABLED, PRINT_AGENT_PREPARE_ARTIFACTS, PRINT_AGENT_AUTO_RELEASE. Existing paid/manual jobs are not converted. New mixed orders are routed to the agent at payment confirmation only if every part was regenerated via server Cairo PDF output before approval and an enrolled device has been explicitly enabled. The regeneration is defense in depth, not a security certification. Review the Poppler execution sandbox/resource limits and driver behavior, run the existing Windows agent against a matching staging URL with synthetic documents, then test the HP Laser and Epson L3350 with real paper before production.

Single shop management (server CLI, no real credentials in documentation):
- print-agent:manage pair (one-time 10-minute code; never share in chat/logs)
- print-agent:manage status
- print-agent:manage enable DEVICE_ID --confirmed (requires all flags and hardware verification)
- print-agent:manage pause DEVICE_ID
- print-agent:manage revoke DEVICE_ID (retains attempts)
- print-agent:manage recover ATTEMPT_ID --confirmed (only paused/revoked device, expired authorization, after physically verifying agent stopped/queue/output; records exception, never retries)
- print-agent:manage manual ORDER_ID --confirmed (only queued order with no unresolved print parts)
- Authenticated operator resolves failed/ambiguous attempts from the order page after checking printer and output; retry uses a new attempt without a new payment.

Persistent per-device idempotency records and attempts are retained to prevent delayed duplicate requests. No customer names, file paths or payment references in protocol payloads. A positive Windows spooler signal is not proof of physical delivery. Never retry an ambiguous outcome blindly.
