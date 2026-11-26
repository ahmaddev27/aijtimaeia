type Props = {
    caption: string;
    headers: string[];
    rows: string[][];
};

/**
 * The text view of a chart for screen readers: the same numbers, as a table.
 * The wrapper is what hides it: Firefox draws a table's caption outside a clipped table box.
 */
export function ChartTable({ caption, headers, rows }: Props) {
    return (
        <div className="sr-only">
            <table>
                <caption>{caption}</caption>
                <thead>
                    <tr>
                        {headers.map((header) => (
                            <th key={header} scope="col">
                                {header}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {rows.map((row) => (
                        <tr key={row[0]}>
                            {row.map((cell, index) => (
                                <td key={index}>{cell}</td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
