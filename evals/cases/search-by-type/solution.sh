echo "PHP: $(grep -rl 'Country::formatRate(' app --include='*.php' | wc -l | tr -d ' '), Blade: $(grep -rl 'Country::formatRate(' resources/views --include='*.blade.php' | wc -l | tr -d ' ')"
