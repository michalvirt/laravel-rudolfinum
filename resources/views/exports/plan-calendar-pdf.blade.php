<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <title>{{ __('exports.plan.title', ['month' => $monthLabel]) }}</title>
        <style>
            @page { margin: 12mm; }
            body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #111; }
            h1 { font-size: 14px; margin: 0 0 8px; }
            table { width: 100%; border-collapse: collapse; table-layout: fixed; }
            th, td { border: 1px solid #999; padding: 3px 4px; text-align: left; vertical-align: top; word-wrap: break-word; }
            th { background: #e5e7eb; font-weight: bold; }
            tr { page-break-inside: avoid; }
            .date { width: 14%; }
            .category { width: 12%; }
            .event { width: 26%; }
            .objects { width: 20%; }
            .staff { width: 14%; }
            .empty { text-align: center; padding: 12px; }
        </style>
    </head>
    <body>
        <h1>{{ __('exports.plan.title', ['month' => $monthLabel]) }}</h1>
        <table>
            <thead>
                <tr>
                    @foreach ($headings as $index => $heading)
                        <th class="{{ ['date', 'category', 'event', 'objects', 'staff', 'staff'][$index] }}">{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse ($rows as $row)
                    <tr>
                        <td>{{ $row['date']->format('d.m.Y') }} {{ Str::ucfirst(mb_substr($row['weekday'], 0, 2)) }}</td>
                        <td>{{ $row['category'] }}</td>
                        <td>{{ $row['event'] }}</td>
                        <td>{{ $row['objects'] }}</td>
                        <td>{{ $row['operators'] }}</td>
                        <td>{{ $row['technics'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td class="empty" colspan="{{ count($headings) }}">{{ __('exports.plan.empty') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </body>
</html>
