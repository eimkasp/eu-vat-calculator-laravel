mkdir -p storage/shots
for page in home map changes; do printf 'x' > "storage/shots/$page.png"; done
printf 'keep me\n' > storage/shots/notes.txt
