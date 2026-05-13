#!/bin/bash
# scripts/lastlog.sh — Example: last 5 login events
# Owner: set with: sudo chown admin:admin scripts/lastlog.sh && chmod 755 scripts/lastlog.sh

echo "🔐 *Last Login Events*"
echo "━━━━━━━━━━━━━━━━━━━━━"
last -n 5 --time-format iso 2>/dev/null || last -n 5
