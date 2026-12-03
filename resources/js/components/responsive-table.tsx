import MoreVertIcon from '@mui/icons-material/MoreVert';
import {
    Box,
    Button,
    IconButton,
    ListItemIcon,
    ListItemText,
    Menu,
    MenuItem,
    Paper,
    Stack,
    Table,
    TableBody,
    TableCell,
    TableContainer,
    TableHead,
    TableRow,
    Tooltip,
    Typography,
} from '@mui/material';
import type { IconButtonProps } from '@mui/material';
import type { Theme } from '@mui/material/styles';
import { useState } from 'react';
import type { ReactNode } from 'react';
import { attentionBackground } from '@/components/attention-sx';
import { useTranslation } from '@/hooks/use-translation';

export type ResponsiveTableColumn<Row> = {
    key: string;
    header: ReactNode;
    /** The cell content. It is also the value of the labelled pair on a phone. */
    render: (row: Row) => ReactNode;
    /** Keep the cell on one line in the table. */
    noWrap?: boolean;
    /** Widest the column may grow in the table, in px; longer text wraps. */
    maxWidth?: number;
};

export type ResponsiveTableAction<Row> = {
    key: string;
    /** Name of the action: tooltip, menu item and the button of a card. */
    label: string;
    /** Accessible name of the icon button in the table, for example `Edit Jana`. */
    ariaLabel: (row: Row) => string;
    icon: ReactNode;
    color?: IconButtonProps['color'];
    onClick: (row: Row) => void;
    /** Hide the action for a row. */
    isHidden?: (row: Row) => boolean;
    /** The reason the action is unavailable for a row, `null` when it is available. */
    disabledReason?: (row: Row) => string | null;
};

type ResponsiveTableProps<Row> = {
    rows: Row[];
    getRowKey: (row: Row) => string;
    columns: ResponsiveTableColumn<Row>[];
    actions?: ResponsiveTableAction<Row>[];
    /** Text shown when there are no rows. */
    emptyMessage: ReactNode;
    /** Minimum width of the table in landscape and on desktop. */
    minWidth?: number;
    /** Marks a row as the selected one (table row and card). */
    isRowSelected?: (row: Row) => boolean;
    /** Highlights a row that needs attention (table row and card). */
    isRowHighlighted?: (row: Row) => boolean;
    /** Pagination or other content under the table or the cards. */
    footer?: ReactNode;
    /** The test id of the table or of the list of cards. */
    testId?: string;
    /** Keep the actions column visible while the table scrolls sideways. */
    pinActions?: boolean;
};

function CardActionsMenu<Row>({
    row,
    actions,
}: {
    row: Row;
    actions: ResponsiveTableAction<Row>[];
}) {
    const { t } = useTranslation();
    const [anchor, setAnchor] = useState<HTMLElement | null>(null);
    const close = () => setAnchor(null);

    if (actions.length === 1) {
        const [action] = actions;
        const disabled = action.disabledReason?.(row) ?? null;

        return (
            <Button
                color={action.color === 'error' ? 'error' : 'primary'}
                startIcon={action.icon}
                disabled={disabled !== null}
                aria-label={action.ariaLabel(row)}
                onClick={() => action.onClick(row)}
            >
                {action.label}
            </Button>
        );
    }

    return (
        <>
            <Button
                startIcon={<MoreVertIcon />}
                aria-haspopup="menu"
                aria-label={t('common.more_actions')}
                onClick={(event) => setAnchor(event.currentTarget)}
            >
                {t('common.actions')}
            </Button>
            <Menu anchorEl={anchor} open={anchor !== null} onClose={close}>
                {actions.map((action) => {
                    const reason = action.disabledReason?.(row) ?? null;

                    return (
                        <MenuItem
                            key={action.key}
                            disabled={reason !== null}
                            aria-label={action.ariaLabel(row)}
                            onClick={() => {
                                close();
                                action.onClick(row);
                            }}
                            sx={{ minHeight: 48 }}
                        >
                            <ListItemIcon
                                sx={{
                                    color:
                                        action.color === 'error'
                                            ? 'error.main'
                                            : undefined,
                                }}
                            >
                                {action.icon}
                            </ListItemIcon>
                            <ListItemText
                                primary={action.label}
                                secondary={reason}
                            />
                        </MenuItem>
                    );
                })}
            </Menu>
        </>
    );
}

/**
 * A table that becomes a list of cards on phones (below `sm`): every column is
 * a labelled pair and the actions sit at the bottom of the card, in a "more"
 * menu when there are several. In landscape and on desktop it is a normal table
 * with a minimum width and compact padding; it scrolls inside its own frame,
 * never the page. All columns and actions stay available in both layouts.
 */
export default function ResponsiveTable<Row>({
    rows,
    getRowKey,
    columns,
    actions = [],
    emptyMessage,
    minWidth = 720,
    isRowSelected,
    isRowHighlighted,
    footer,
    testId,
    pinActions = false,
}: ResponsiveTableProps<Row>) {
    const { t } = useTranslation();
    const visibleActions = (row: Row) =>
        actions.filter((action) => !action.isHidden?.(row));
    const pinnedActionSx = (theme: Theme) => {
        const palette = (theme.vars ?? theme).palette;

        return {
            position: 'sticky',
            right: 0,
            zIndex: 1,
            // Opaque paper hides columns scrolling underneath. The same overlay
            // the row uses is painted on top, so the action cell follows the hover.
            backgroundColor: palette.background.paper,
            '.MuiTableBody-root .MuiTableRow-hover:hover &': {
                backgroundImage: `linear-gradient(${palette.action.hover}, ${palette.action.hover})`,
            },
        };
    };

    const cards = (
        <Stack
            spacing={1.5}
            component="ul"
            sx={{
                m: 0,
                p: 0,
                listStyle: 'none',
                display: { sm: 'none' },
            }}
        >
            {rows.length === 0 && (
                <Paper variant="outlined" sx={{ p: 2, textAlign: 'center' }}>
                    {emptyMessage}
                </Paper>
            )}
            {rows.map((row) => {
                const rowActions = visibleActions(row);

                return (
                    <Paper
                        key={getRowKey(row)}
                        component="li"
                        variant="outlined"
                        data-testid="responsive-table-card"
                        sx={{
                            overflow: 'hidden',
                            ...(isRowSelected?.(row) && {
                                borderColor: 'primary.main',
                                bgcolor: 'action.selected',
                            }),
                            ...(isRowHighlighted?.(row) && {
                                bgcolor: attentionBackground,
                            }),
                        }}
                    >
                        <Box
                            component="dl"
                            sx={{
                                m: 0,
                                p: 2,
                                display: 'grid',
                                gridTemplateColumns: 'minmax(0, 1fr)',
                                rowGap: 1.5,
                            }}
                        >
                            {columns.map((column) => (
                                <Box key={column.key} sx={{ minWidth: 0 }}>
                                    <Typography
                                        component="dt"
                                        variant="caption"
                                        sx={{ color: 'text.secondary' }}
                                    >
                                        {column.header}
                                    </Typography>
                                    <Box
                                        component="dd"
                                        sx={{
                                            m: 0,
                                            overflowWrap: 'anywhere',
                                        }}
                                    >
                                        {column.render(row)}
                                    </Box>
                                </Box>
                            ))}
                        </Box>
                        {rowActions.length > 0 && (
                            <Box
                                sx={{
                                    display: 'flex',
                                    justifyContent: 'flex-end',
                                    px: 1,
                                    py: 0.5,
                                    borderTop: 1,
                                    borderColor: 'divider',
                                }}
                            >
                                <CardActionsMenu
                                    row={row}
                                    actions={rowActions}
                                />
                            </Box>
                        )}
                    </Paper>
                );
            })}
            {footer}
        </Stack>
    );

    return (
        <Box data-testid={testId}>
            {cards}
            <TableContainer
                component={Paper}
                variant="outlined"
                sx={{ display: { xs: 'none', sm: 'block' } }}
            >
                <Table
                    sx={(theme) => ({
                        minWidth,
                        [theme.breakpoints.down('lg')]: {
                            '& .MuiTableCell-root': { px: 1.5, py: 1 },
                        },
                    })}
                >
                    <TableHead>
                        <TableRow>
                            {columns.map((column) => (
                                <TableCell key={column.key}>
                                    {column.header}
                                </TableCell>
                            ))}
                            {actions.length > 0 && (
                                <TableCell
                                    align="right"
                                    sx={pinActions ? pinnedActionSx : undefined}
                                >
                                    {t('common.actions')}
                                </TableCell>
                            )}
                        </TableRow>
                    </TableHead>
                    <TableBody>
                        {rows.map((row) => (
                            <TableRow
                                key={getRowKey(row)}
                                hover
                                selected={isRowSelected?.(row) ?? false}
                                sx={
                                    isRowHighlighted?.(row)
                                        ? { bgcolor: attentionBackground }
                                        : undefined
                                }
                            >
                                {columns.map((column) => (
                                    <TableCell
                                        key={column.key}
                                        sx={
                                            column.noWrap
                                                ? { whiteSpace: 'nowrap' }
                                                : column.maxWidth !== undefined
                                                  ? {
                                                        maxWidth:
                                                            column.maxWidth,
                                                        overflowWrap:
                                                            'anywhere',
                                                    }
                                                  : undefined
                                        }
                                    >
                                        {column.render(row)}
                                    </TableCell>
                                ))}
                                {actions.length > 0 && (
                                    <TableCell
                                        align="right"
                                        sx={
                                            pinActions
                                                ? [
                                                      pinnedActionSx,
                                                      { whiteSpace: 'nowrap' },
                                                  ]
                                                : { whiteSpace: 'nowrap' }
                                        }
                                    >
                                        {visibleActions(row).map((action) => {
                                            const reason =
                                                action.disabledReason?.(row) ??
                                                null;

                                            return (
                                                <Tooltip
                                                    key={action.key}
                                                    title={
                                                        reason ?? action.label
                                                    }
                                                >
                                                    <span>
                                                        <IconButton
                                                            aria-label={action.ariaLabel(
                                                                row,
                                                            )}
                                                            color={action.color}
                                                            disabled={
                                                                reason !== null
                                                            }
                                                            onClick={() =>
                                                                action.onClick(
                                                                    row,
                                                                )
                                                            }
                                                        >
                                                            {action.icon}
                                                        </IconButton>
                                                    </span>
                                                </Tooltip>
                                            );
                                        })}
                                    </TableCell>
                                )}
                            </TableRow>
                        ))}
                        {rows.length === 0 && (
                            <TableRow>
                                <TableCell
                                    colSpan={
                                        columns.length +
                                        (actions.length > 0 ? 1 : 0)
                                    }
                                    align="center"
                                >
                                    {emptyMessage}
                                </TableCell>
                            </TableRow>
                        )}
                    </TableBody>
                </Table>
                {footer}
            </TableContainer>
        </Box>
    );
}
