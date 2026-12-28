inline_fixture seed
drain_links(){
    for _ in {1..20}; do
        concrete task:export-editorial-markdown --incremental
        inline_fixture ready
        if [[ -f $test_dir/links.ready ]]; then
            rm "$test_dir/links.ready"
            return 0
        fi
    done
    return 1
}
drain_links
numeric_url=$(cat "$test_dir/numeric.url")
uuid_url=$(cat "$test_dir/uuid.url")
[[ $numeric_url == "$origin/"* && $uuid_url == "$origin/"* && $numeric_url != "$uuid_url" ]]
for phase in initial deny-uuid restore-uuid deny-numeric restore-numeric reconciled; do
    case "$phase" in
        initial) ;;
        reconciled) drain_links ;;
        *) inline_fixture "$phase" ;;
    esac
    index="$test_dir/$phase-index"
    fetch -f -D "$index.headers" "$origin/llms-index.txt" > "$index"
    grep -Eiq '^Cache-Control:.*no-store' "$index.headers"
    grep -Fq "$origin/tripods.md" "$index"
    for name in numeric uuid mixed; do
        body="$test_dir/$phase-$name"
        path="$origin/inline-$name.md"
        status=$(fetch -o "$body" -D "$body.headers" -w '%{http_code}' "$path")
        echo "Inline HTTP $phase $name $status"
        grep -Eiq '^Cache-Control:.*no-store' "$body.headers"
        if [[ $phase == deny-* && ( $name == mixed || $phase == "deny-$name" ) ]]; then
            test "$status" = 404
            test ! -s "$body"
            if grep -Fq "$path" "$index"; then exit 1; fi
        else
            test "$status" = 200
            grep -Eiq '^Content-Type: text/markdown' "$body.headers"
            grep -Fq "$path" "$index"
            image=$numeric_url
            link=$uuid_url
            if [[ $name == uuid ]]; then image=$uuid_url; fi
            if [[ $name == numeric ]]; then link=$numeric_url; fi
            grep -Fq "[![Diagram]($image)]($link)" "$body"
            grep -Fq 'Test caption' "$body"
            if grep -Fq 'download_file/view_inline' "$body"; then exit 1; fi
            if [[ $phase != initial ]]; then cmp "$test_dir/initial-$name" "$body"; fi
        fi
    done
done
echo 'Verified numeric, UUID and independent inline targets, live revocation, index and recovery.'
