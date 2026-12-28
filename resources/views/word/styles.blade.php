<w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
<w:docDefaults>
<w:rPrDefault><w:rPr><w:rFonts w:ascii="{{ $font }}" w:hAnsi="{{ $font }}" w:eastAsia="{{ $font }}" w:cs="{{ $font }}"/><w:sz w:val="{{ $fontSize * 2 }}"/><w:szCs w:val="{{ $fontSize * 2 }}"/><w:lang w:val="en-US" w:bidi="ar-SA"/></w:rPr></w:rPrDefault>
<w:pPrDefault><w:pPr><w:spacing w:after="60" w:line="360" w:lineRule="auto"/></w:pPr></w:pPrDefault>
</w:docDefaults>
<w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:pPr><w:bidi/></w:pPr></w:style>
<w:style w:type="paragraph" w:styleId="LetterSubject"><w:name w:val="Letter Subject"/><w:basedOn w:val="Normal"/><w:rPr><w:sz w:val="{{ ($fontSize + 2) * 2 }}"/><w:szCs w:val="{{ ($fontSize + 2) * 2 }}"/></w:rPr></w:style>
<w:style w:type="paragraph" w:styleId="LetterCell"><w:name w:val="Letter Cell"/><w:basedOn w:val="Normal"/><w:pPr><w:spacing w:after="0" w:line="300" w:lineRule="auto"/></w:pPr><w:rPr><w:sz w:val="{{ ($fontSize - 2) * 2 }}"/><w:szCs w:val="{{ ($fontSize - 2) * 2 }}"/></w:rPr></w:style>
</w:styles>
