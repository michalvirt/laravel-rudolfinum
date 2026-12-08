/// <reference types="vite/client" />

declare module 'virtual:app-icon' {
    import type { SvgIconComponent } from '@mui/icons-material';

    const AppIcon: SvgIconComponent | null;
    export default AppIcon;
}
