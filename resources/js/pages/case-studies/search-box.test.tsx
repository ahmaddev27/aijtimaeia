// @vitest-environment jsdom
import { cleanup, fireEvent, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import '@/test/dom';
import { CaseStudySearchBox } from './search-box';

afterEach(cleanup);

describe('CaseStudySearchBox', () => {
    it('has a label, is at least 44px tall and sends what is typed', () => {
        const onChange = vi.fn();

        render(
            <CaseStudySearchBox value="" error={null} onChange={onChange} />,
        );
        const box = screen.getByLabelText('بحث بالاسم أو رقم الهوية');
        fireEvent.change(box, { target: { value: 'خالد' } });

        expect(box.className).toContain('min-h-11');
        expect(onChange).toHaveBeenCalledWith('خالد');
        expect(screen.queryByLabelText('مسح البحث')).toBeNull();
    });

    it('clears the text with its own button', () => {
        const onChange = vi.fn();

        render(
            <CaseStudySearchBox
                value="خالد"
                error={null}
                onChange={onChange}
            />,
        );
        fireEvent.click(screen.getByLabelText('مسح البحث'));

        expect(onChange).toHaveBeenCalledWith('');
    });

    it('says under the box why the text cannot be searched', () => {
        render(
            <CaseStudySearchBox
                value="1"
                error="أدخل اسماً من حرفين على الأقل أو رقم هوية من 9 أرقام."
                onChange={() => {}}
            />,
        );
        const box = screen.getByLabelText('بحث بالاسم أو رقم الهوية');

        expect(
            screen.getByText(
                'أدخل اسماً من حرفين على الأقل أو رقم هوية من 9 أرقام.',
            ),
        ).toBeTruthy();
        expect(box.getAttribute('aria-invalid')).toBe('true');
    });
});
