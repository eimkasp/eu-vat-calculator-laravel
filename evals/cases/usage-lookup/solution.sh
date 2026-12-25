for name in vatRate comparable fold recordSuccess supplement vatRateRules; do
    uses=$(git grep -wn "$name" -- app config database resources routes tests | grep -vcE "function $name\\(" || true)
    if [ "$uses" -gt 0 ]; then echo "$name: used"; else echo "$name: unused"; fi
done
