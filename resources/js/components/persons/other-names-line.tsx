/** The other spellings of a name found in the imported files, as a muted line under the name (#385). */
export function OtherNamesLine({ names }: { names: unknown }) {
    const list = otherNamesOf(names);

    if (list.length === 0) {
        return null;
    }

    return (
        <p className="mt-0.5 text-xs font-normal break-words text-muted-foreground">
            ورد أيضاً باسم: {list.join('، ')}
        </p>
    );
}

/** The strings of an `other_names` value; anything else is no names. */
export function otherNamesOf(value: unknown): string[] {
    return Array.isArray(value)
        ? value.filter(
              (name): name is string =>
                  typeof name === 'string' && name !== '',
          )
        : [];
}
