#!/bin/bash
# scripts/stats.sh — Example: system stats
# Owner: set with: sudo chown tacoen:tacoen scripts/stats.sh && chmod 755 scripts/stats.sh

echo "📊 *Server Stats*"
echo "━━━━━━━━━━━━━━━━"
echo "🕐 Waktu   : $(date '+%Y-%m-%d %H:%M:%S')"
echo "⏱ Uptime  : $(uptime -p)"
echo "💾 RAM     : $(free -h | awk '/^Mem:/{print $3"/"$2}')"
echo "💽 Disk    : $(df -h / | awk 'NR==2{print $3"/"$2" ("$5")"}')"
echo "🔥 Load    : $(cat /proc/loadavg | awk '{print $1,$2,$3}')"
