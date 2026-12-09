import * as React from "react"

import {
  Sheet,
  SheetContent,
  SheetDescription,
  SheetHeader,
  SheetTitle,
} from "@/components/ui/sheet"

type Props = Omit<React.ComponentProps<typeof Sheet>, "children"> & {
  side: "left" | "right"
  width: string
  children: React.ReactNode
}

/** The sidebar as a drawer on phones, loaded when first opened (see MobileSidebar in sidebar.tsx). */
export default function SidebarMobileSheet({
  side,
  width,
  children,
  ...props
}: Props) {
  return (
    <Sheet {...props}>
      <SheetHeader className="sr-only">
        <SheetTitle>القائمة الرئيسية</SheetTitle>
        <SheetDescription>تعرض القائمة الجانبية على الجوال.</SheetDescription>
      </SheetHeader>
      <SheetContent
        data-sidebar="sidebar"
        data-slot="sidebar"
        data-mobile="true"
        className="bg-sidebar text-sidebar-foreground w-(--sidebar-width) p-0 [&>button]:hidden"
        style={{ "--sidebar-width": width } as React.CSSProperties}
        side={side}
      >
        <div className="flex h-full w-full flex-col">{children}</div>
      </SheetContent>
    </Sheet>
  )
}
