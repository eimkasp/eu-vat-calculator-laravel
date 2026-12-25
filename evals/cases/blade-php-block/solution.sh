python3 - <<'PY'
path = 'resources/views/livewire/changelog.blade.php'
view = open(path).read()
view = view.replace("""        'removed' => 'bg-surface-muted text-ink-muted',
    ];
""", """        'removed' => 'bg-surface-muted text-ink-muted',
    ];
    $perYear = collect($releases)
        ->filter(fn (array $release) => $release['version'] !== 'Unreleased' && $release['date'])
        ->countBy(fn (array $release) => substr($release['date'], 0, 4))
        ->sortKeysDesc()
        ->map(fn (int $count, int|string $year) => "{$year}: {$count}")
        ->implode(', ');
""")
view = view.replace("""                </ol>
            @endif
""", """                </ol>
                <p class="mt-10 text-sm text-ink-muted" data-releases-per-year>Releases per year: {{ $perYear }}</p>
            @endif
""")
open(path, 'w').write(view)
PY
