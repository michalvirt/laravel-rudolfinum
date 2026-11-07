import { Chip, Tooltip } from '@mui/material';
import type { PlanCategory, PlanObject } from '@/types';

/**
 * The label may wrap, so a long text is never cut off on a narrow screen.
 */
export const wrappingLabelSx = {
    height: 'auto',
    minHeight: 24,
    '& .MuiChip-label': {
        display: 'block',
        whiteSpace: 'normal',
        overflowWrap: 'anywhere',
        py: 0.25,
    },
};

export default function PlanObjectChip({
    object,
    onClick,
    onDelete,
}: {
    object: PlanObject;
    onClick?: () => void;
    onDelete?: () => void;
}) {
    const { background_color, font_color, label } = object.category;

    return (
        <Tooltip title={label}>
            <Chip
                label={object.text}
                size="small"
                onClick={onClick}
                onDelete={onDelete}
                sx={{
                    ...wrappingLabelSx,
                    bgcolor: background_color,
                    color: font_color,
                    '&:hover': { bgcolor: background_color, opacity: 0.9 },
                    '& .MuiChip-deleteIcon': {
                        color: font_color,
                        opacity: 0.7,
                    },
                }}
            />
        </Tooltip>
    );
}

/**
 * The name of an event category in its colors, shown in the date part of a day.
 */
export function PlanCategoryChip({ category }: { category: PlanCategory }) {
    return (
        <Chip
            label={category.label}
            size="small"
            sx={{
                ...wrappingLabelSx,
                bgcolor: category.background_color,
                color: category.font_color,
            }}
        />
    );
}
