import { ChevronDown, ChevronLeft, ChevronRight, ChevronUp } from "lucide-react"
import * as React from "react"
import { DayPicker } from "react-day-picker"
import type { ChevronProps } from "react-day-picker"

import {
  DAY_INITIALS,
  DAY_NAMES,
  MONTH_NAMES,
  todayDate,
} from "@/lib/date-calendar"
import { cn } from "@/lib/utils"

const CHEVRONS = {
  left: ChevronLeft,
  right: ChevronRight,
  up: ChevronUp,
  down: ChevronDown,
}

function Chevron({ orientation = "left", className }: ChevronProps) {
  const Icon = CHEVRONS[orientation]

  return <Icon aria-hidden="true" className={cn("size-4", className)} />
}

const formatters = {
  formatCaption: (month: Date) =>
    `${MONTH_NAMES[month.getMonth()]} ${month.getFullYear()}`,
  formatMonthDropdown: (month: Date) => MONTH_NAMES[month.getMonth()],
  formatYearDropdown: (year: Date) => String(year.getFullYear()),
  formatDay: (day: Date) => String(day.getDate()),
  formatWeekdayName: (day: Date) => DAY_INITIALS[day.getDay()],
}

const labels = {
  labelNav: () => "التنقل بين الأشهر",
  labelGrid: (month: Date) =>
    `${MONTH_NAMES[month.getMonth()]} ${month.getFullYear()}`,
  labelMonthDropdown: () => "الشهر",
  labelYearDropdown: () => "السنة",
  labelNext: () => "الشهر التالي",
  labelPrevious: () => "الشهر السابق",
  labelWeekday: (day: Date) => DAY_NAMES[day.getDay()],
  labelDayButton: (
    day: Date,
    modifiers: { today?: boolean; selected?: boolean }
  ) =>
    [
      `${DAY_NAMES[day.getDay()]} ${day.getDate()} ${MONTH_NAMES[day.getMonth()]} ${day.getFullYear()}`,
      modifiers.today ? "اليوم" : "",
      modifiers.selected ? "محدد" : "",
    ]
      .filter(Boolean)
      .join("، "),
}

const navButton =
  "inline-flex size-10 items-center justify-center rounded-md border border-input bg-background text-foreground outline-none transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none disabled:opacity-40 md:size-8"

const edge = "[&>button]:bg-primary [&>button]:text-primary-foreground [&>button]:hover:bg-primary/90"

/**
 * The one calendar of the app (react-day-picker v9, styled with the theme tokens only: its own
 * style.css is not loaded, so the strict CSP and the bundle stay untouched). RTL, Saturday-first,
 * Western digits and Levantine month names.
 */
function Calendar({
  className,
  classNames,
  showOutsideDays = false,
  ...props
}: React.ComponentProps<typeof DayPicker>) {
  const inRange = props.mode === "range"

  return (
    <DayPicker
      dir="rtl"
      weekStartsOn={6}
      numerals="latn"
      today={todayDate()}
      showOutsideDays={showOutsideDays}
      formatters={formatters}
      labels={labels}
      components={{ Chevron }}
      className={cn("w-fit select-none", className)}
      classNames={{
        root: "w-fit",
        months: "relative flex flex-col gap-6 md:flex-row",
        month: "flex flex-col gap-3",
        nav: "absolute inset-x-0 top-0 z-10 flex items-center justify-between",
        button_previous: navButton,
        button_next: navButton,
        month_caption: "flex h-10 w-full items-center justify-center px-12 md:h-8",
        dropdowns: "flex items-center justify-center gap-1.5 text-sm font-medium",
        dropdown_root:
          "relative inline-flex h-9 items-center rounded-md border border-input bg-background has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-ring",
        dropdown: "absolute inset-0 cursor-pointer opacity-0",
        caption_label:
          "inline-flex items-center gap-1 ps-2 pe-1.5 text-sm font-medium [&>svg]:size-3.5 [&>svg]:text-muted-foreground",
        month_grid: "w-full border-collapse",
        weekdays: "flex",
        weekday: "w-10 text-center text-xs font-normal text-muted-foreground md:w-9",
        week: "mt-1 flex w-full",
        day: "relative p-0 text-center text-sm",
        day_button:
          "inline-flex size-10 items-center justify-center rounded-md text-sm font-normal tabular-nums outline-none transition-colors hover:bg-accent focus-visible:ring-2 focus-visible:ring-ring disabled:pointer-events-none md:size-9",
        today: "[&>button]:border [&>button]:border-primary/40 [&>button]:font-semibold",
        selected: inRange ? "" : edge,
        range_start: cn(edge, "rounded-s-md bg-primary/10"),
        range_end: cn(edge, "rounded-e-md bg-primary/10"),
        range_middle:
          "bg-primary/10 [&>button]:rounded-none [&>button]:text-foreground [&>button]:hover:bg-primary/20",
        disabled: "text-muted-foreground opacity-40",
        outside: "text-muted-foreground opacity-50",
        hidden: "invisible",
        ...classNames,
      }}
      {...props}
    />
  )
}

export { Calendar }
