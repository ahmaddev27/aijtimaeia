// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import type { ComponentProps } from 'react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { TooltipProvider } from '@/components/ui/tooltip';
import '@/test/dom';
import { CaseStudySearchBox } from './search-box';

afterEach(cleanup);

const show = (props: ComponentProps<typeof CaseStudySearchBox>) =>
    render(
        <TooltipProvider>
            <CaseStudySearchBox {...props} />
        </TooltipProvider>,
    );

describe('CaseStudySearchBox', () => {
    it('has a label, is at least 44px tall and sends what is typed', () => {
        const onChange = vi.fn();

        show({ value: '', error: null, onChange });
        const box = screen.getByLabelText('بحث بالاسم أو رقم الهوية');
        fireEvent.change(box, { target: { value: 'خالد' } });

        expect(box.className).toContain('min-h-11');
        expect(onChange).toHaveBeenCalledWith('خالد');
        expect(screen.queryByLabelText('مسح البحث')).toBeNull();
    });

    it('clears the text with its own button', () => {
        const onChange = vi.fn();

        show({ value: 'خالد', error: null, onChange });
        fireEvent.click(screen.getByLabelText('مسح البحث'));

        expect(onChange).toHaveBeenCalledWith('');
    });

    it('says under the box why the text cannot be searched', () => {
        show({
            value: '1',
            error: 'أدخل اسماً من حرفين على الأقل أو 3 أرقام على الأقل من رقم الهوية (حتى 12 رقماً).',
            onChange: () => {},
        });
        const box = screen.getByLabelText('بحث بالاسم أو رقم الهوية');

        expect(
            screen.getByText(
                'أدخل اسماً من حرفين على الأقل أو 3 أرقام على الأقل من رقم الهوية (حتى 12 رقماً).',
            ),
        ).toBeTruthy();
        expect(box.getAttribute('aria-invalid')).toBe('true');
    });
});
