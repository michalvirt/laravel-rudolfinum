import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import babel from '@rolldown/plugin-babel';
import react, { reactCompilerPreset } from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import { blue } from '@mui/material/colors';
import {
    existsSync,
    mkdirSync,
    readFileSync,
    rmSync,
    writeFileSync,
} from 'node:fs';
import { resolve } from 'node:path';
import { compileFunction } from 'node:vm';
import sharp from 'sharp';
import type { Plugin } from 'vite-plus';
import { defineConfig, lazyPlugins, loadEnv } from 'vite-plus';

type IconNode = { type: string; props: Record<string, unknown> };

const iconsDirectory = resolve('node_modules/@mui/icons-material');
const faviconDirectory = resolve('public/app-icon');

const iconColor = blue[700];
const darkIconColor = blue[200];

/**
 * The SVG elements of a Material icon, read from its CommonJS module with
 * React and MUI replaced by stubs that return the element tree.
 */
function iconElements(iconName: string): string {
    const element = (
        type: string,
        props: Record<string, unknown>,
    ): IconNode => ({
        type,
        props,
    });
    const stubs: Record<string, unknown> = {
        '@babel/runtime/helpers/interopRequireDefault': {
            default: (module: unknown) => module,
        },
        './utils/createSvgIcon': { default: (node: unknown) => node },
        'react/jsx-runtime': { jsx: element, jsxs: element },
    };
    const module: { exports: { default?: IconNode | IconNode[] } } = {
        exports: {},
    };

    compileFunction(
        readFileSync(resolve(iconsDirectory, `${iconName}.js`), 'utf8'),
        ['exports', 'require', 'module'],
    )(module.exports, (id: string) => stubs[id], module);

    const toSvg = (node: IconNode | IconNode[]): string => {
        if (Array.isArray(node)) {
            return node.map(toSvg).join('');
        }

        const { children, ...attributes } = node.props;
        const attributeList = Object.entries(attributes)
            .map(
                ([key, value]) =>
                    ` ${key.replace(/[A-Z]/g, (letter) => `-${letter.toLowerCase()}`)}="${String(value)}"`,
            )
            .join('');

        return `<${node.type}${attributeList}>${children === undefined ? '' : toSvg(children as IconNode | IconNode[])}</${node.type}>`;
    };

    return toSvg(module.exports.default ?? []);
}

/**
 * An ICO file holding the PNG images as they are, which every browser supports.
 */
function ico(images: { size: number; png: Buffer }[]): Buffer {
    const header = Buffer.alloc(6 + images.length * 16);
    header.writeUInt16LE(1, 2);
    header.writeUInt16LE(images.length, 4);

    let offset = header.length;
    images.forEach(({ size, png }, index) => {
        const entry = 6 + index * 16;
        header.writeUInt8(size % 256, entry);
        header.writeUInt8(size % 256, entry + 1);
        header.writeUInt16LE(1, entry + 4);
        header.writeUInt16LE(32, entry + 6);
        header.writeUInt32LE(png.length, entry + 8);
        header.writeUInt32LE(offset, entry + 12);
        offset += png.length;
    });

    return Buffer.concat([header, ...images.map(({ png }) => png)]);
}

/**
 * Writes `favicon.svg` (blue, light blue in dark mode), `favicon.ico` and
 * `apple-touch-icon.png` (on white, as iOS fills transparency with black).
 */
async function writeFavicons(iconName: string): Promise<void> {
    const elements = iconElements(iconName);
    const svg = (content: string) =>
        `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">${content}</svg>`;
    const png = (content: string, size: number) =>
        sharp(Buffer.from(svg(content)), { density: 72 * (size / 24) })
            .resize(size, size)
            .png()
            .toBuffer();
    const colored = `<g fill="${iconColor}">${elements}</g>`;

    mkdirSync(faviconDirectory, { recursive: true });
    writeFileSync(
        resolve(faviconDirectory, 'favicon.svg'),
        svg(
            `<style>g{fill:${iconColor}}@media (prefers-color-scheme:dark){g{fill:${darkIconColor}}}</style><g>${elements}</g>`,
        ),
    );
    writeFileSync(
        resolve(faviconDirectory, 'favicon.ico'),
        ico(
            await Promise.all(
                [16, 32, 48].map(async (size) => ({
                    size,
                    png: await png(colored, size),
                })),
            ),
        ),
    );
    writeFileSync(
        resolve(faviconDirectory, 'apple-touch-icon.png'),
        await png(
            `<rect width="24" height="24" fill="#fff"/><g transform="translate(4 4) scale(0.6667)" fill="${iconColor}">${elements}</g>`,
            180,
        ),
    );
}

/**
 * Exposes the Material icon named by `APP_ICON` as `virtual:app-icon`, so only
 * that icon is bundled, and generates the favicons from it into
 * `public/app-icon`. Changing `APP_ICON` needs a new build.
 */
function appIcon(): Plugin {
    const virtualId = 'virtual:app-icon';
    const resolvedId = `\0${virtualId}`;
    let iconName = '';
    let isSsrBuild = false;

    return {
        name: 'app-icon',
        configResolved(config) {
            iconName = (
                loadEnv(config.mode, config.envDir || process.cwd(), '')
                    .APP_ICON ?? ''
            ).trim();
            isSsrBuild = Boolean(config.build.ssr);
        },
        async buildStart() {
            if (
                iconName !== '' &&
                (!/^[A-Z][A-Za-z0-9]*$/.test(iconName) ||
                    !existsSync(resolve(iconsDirectory, `${iconName}.js`)))
            ) {
                this.error(
                    `APP_ICON "${iconName}" is not a Material icon, see https://mui.com/material-ui/material-icons/`,
                );
            }

            if (isSsrBuild) {
                return;
            }

            rmSync(faviconDirectory, { recursive: true, force: true });

            if (iconName !== '') {
                await writeFavicons(iconName);
            }
        },
        resolveId(id) {
            return id === virtualId ? resolvedId : undefined;
        },
        load(id) {
            if (id !== resolvedId) {
                return undefined;
            }

            return iconName === ''
                ? 'export default null;'
                : `export { default } from '@mui/icons-material/${iconName}';`;
        },
    };
}

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({
            input: ['resources/js/app.tsx'],
            refresh: true,
            fonts: [
                bunny('Instrument Sans', {
                    weights: [400, 500, 600],
                }),
            ],
        }),
        inertia(),
        react(),
        babel({
            presets: [reactCompilerPreset()],
        }),
        wayfinder({
            formVariants: true,
        }),
        appIcon(),
    ]),
    server: {
        watch: {
            ignored: [
                '**/.agents/**',
                '**/.claude/**',
                '**/.cursor/**',
                '**/.junie/**',
                '**/vendor/**',
            ],
        },
    },
    lint: {
        ignorePatterns: [
            'vendor/**',
            'node_modules/**',
            'public/**',
            'bootstrap/ssr/**',
            'resources/js/actions/**',
            'resources/js/components/ui/*',
            'resources/js/routes/**',
            'resources/js/wayfinder/**',
        ],
        options: {
            denyWarnings: true,
            typeAware: true,
        },
    },
    fmt: {
        printWidth: 80,
        tabWidth: 4,
        singleQuote: true,
        semi: true,
        singleAttributePerLine: false,
        htmlWhitespaceSensitivity: 'css',
        ignorePatterns: [
            '.ai/**',
            '.github/**',
            'composer.json',
            'resources/js/components/ui/*',
            'resources/views/mail/*',
        ],
    },
    ...(process.env.VITE_SSR_NO_EXTERNAL === '1'
        ? {
              ssr: { noExternal: true },
              build: { sourcemap: false },
          }
        : {}),
});
