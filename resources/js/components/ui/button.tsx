import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import type { LucideIcon } from "lucide-react"
import * as React from "react"

import { Spinner } from "@/components/ui/spinner"
import {
  Tooltip,
  TooltipContent,
  TooltipTrigger,
} from "@/components/ui/tooltip"
import { cn } from "@/lib/utils"

const buttonVariants = cva(
  "inline-flex items-center justify-center gap-2 whitespace-nowrap rounded-md text-sm font-medium transition-[color,box-shadow,transform] duration-150 active:scale-[0.98] motion-reduce:transition-none motion-reduce:active:scale-100 disabled:pointer-events-none disabled:opacity-50 [&_svg]:pointer-events-none [&_svg:not([class*='size-'])]:size-4 [&_svg]:shrink-0 outline-none focus-visible:border-ring focus-visible:ring-ring/50 focus-visible:ring-[3px] aria-invalid:ring-destructive/20 dark:aria-invalid:ring-destructive/40 aria-invalid:border-destructive",
  {
    variants: {
      variant: {
        default:
          "bg-primary text-primary-foreground shadow-xs hover:bg-primary/90",
        destructive:
          "bg-destructive text-white shadow-xs hover:bg-destructive/90 focus-visible:ring-destructive/20 dark:focus-visible:ring-destructive/40",
        outline:
          "border border-input bg-background shadow-xs hover:bg-accent hover:text-accent-foreground",
        secondary: "bg-primary/10 text-primary hover:bg-primary/15",
        "soft-destructive":
          "bg-destructive/10 text-destructive hover:bg-destructive/15 focus-visible:ring-destructive/20 dark:focus-visible:ring-destructive/40",
        ghost: "hover:bg-accent hover:text-accent-foreground",
        link: "text-primary underline-offset-4 hover:underline",
      },
      size: {
        default: "h-11 px-4 py-2 md:h-9 has-[>svg]:px-3",
        sm: "h-11 rounded-md px-3 md:h-8 has-[>svg]:px-2.5",
        lg: "h-11 rounded-md px-6 md:h-10 has-[>svg]:px-4",
        icon: "size-11 md:size-9",
      },
    },
    defaultVariants: {
      variant: "default",
      size: "default",
    },
  }
)

type ButtonProps = React.ComponentProps<"button"> &
  VariantProps<typeof buttonVariants> & {
    asChild?: boolean
    /** Shows a spinner, disables the button and keeps its width unchanged. */
    loading?: boolean
    /** A lucide icon shown on the start side of the label. */
    icon?: LucideIcon
  }

function Button({
  className,
  variant,
  size,
  asChild = false,
  loading = false,
  disabled,
  icon: Icon,
  children,
  ...props
}: ButtonProps) {
  const Comp = asChild ? Slot : "button"
  const iconSize = size === "lg" ? "size-[18px]" : "size-4"
  // With asChild the child is the element, so neither the icon nor a spinner can be injected:
  // put the icon inside the child, or use a real button (e.g. DownloadButton) for a loading state.
  // Without an icon the label stays in the layout and the spinner overlays it, so the width holds.
  const showOverlay = loading && !asChild && !Icon
  const label = props["aria-label"]

  const button = (
    <Comp
      data-slot="button"
      className={cn(
        buttonVariants({ variant, size, className }),
        showOverlay && "relative"
      )}
      disabled={disabled || loading}
      aria-busy={loading || undefined}
      {...props}
    >
      {asChild ? (
        children
      ) : showOverlay ? (
        <>
          <span className="invisible inline-flex items-center gap-2">
            {children}
          </span>
          <Spinner className="absolute" aria-hidden="true" aria-label={undefined} role="presentation" />
        </>
      ) : (
        <>
          {Icon &&
            (loading ? (
              <Spinner
                className={iconSize}
                aria-hidden="true"
                aria-label={undefined}
                role="presentation"
              />
            ) : (
              <Icon aria-hidden="true" className={iconSize} />
            ))}
          {children}
        </>
      )}
    </Comp>
  )

  if (size !== "icon" || !label) {
    return button
  }

  return (
    // The TooltipProvider comes from app.tsx / ssr.tsx and wraps every page, dialog and sheet
    // (portals keep the React context), so the button does not mount its own.
    <Tooltip>
      <TooltipTrigger asChild>{button}</TooltipTrigger>
      <TooltipContent>{label}</TooltipContent>
    </Tooltip>
  )
}

export { Button, buttonVariants }
export type { ButtonProps }
