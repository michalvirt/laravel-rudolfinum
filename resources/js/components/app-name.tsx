import { usePage } from '@inertiajs/react';
import AppIcon from 'virtual:app-icon';

/**
 * Splits the name at the space closest to its middle; a single word stays whole.
 */
function splitAtMiddle(name: string): [string, string] {
    const middle = name.length / 2;
    let split = -1;

    for (
        let index = name.indexOf(' ');
        index !== -1;
        index = name.indexOf(' ', index + 1)
    ) {
        if (
            split === -1 ||
            Math.abs(index - middle) < Math.abs(split - middle)
        ) {
            split = index;
        }
    }

    return split === -1
        ? [name, '']
        : [name.slice(0, split), name.slice(split + 1)];
}

/**
 * The application name with the icon of `APP_ICON` placed at
 * `APP_ICON_POSITION`: before the name, after it, or between its words.
 */
export default function AppName() {
    const { name, icon_position: position } = usePage().props;

    if (AppIcon === null) {
        return name;
    }

    const icon = (
        <AppIcon
            data-testid="app-icon"
            sx={{ fontSize: '1.2em', verticalAlign: '-0.25em' }}
        />
    );

    if (position === 'start') {
        return (
            <>
                {icon} {name}
            </>
        );
    }

    const [before, after] =
        position === 'middle' ? splitAtMiddle(name) : [name, ''];

    return (
        <>
            {before} {icon}
            {after !== '' && ` ${after}`}
        </>
    );
}
