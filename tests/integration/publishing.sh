# Exercise the saved Dashboard settings against guest requests.
save_publishing() {
    local redirects
    redirects=$(ui --write-out '%{num_redirects}' "$@") || return 1
    # Validation errors render the form with HTTP 200 and can retain the previous mode.
    if [[ $redirects == 0 ]]; then
        echo "Dashboard rejected publishing settings on $backend" >&2
        grep -Eo 'The selected guest verifier did not respond correctly|The private PHP-FPM check failed|The requested index path is already in use' "$page" >&2 || true
        return 1
    fi
}
publishing_matrix() {
    local method bits pages list apps doc index json token address body="$test_dir/published"
    local status type active
    fixture dashboard-relist
    for method in direct stored incremental; do
        for bits in 7 6 5 4 3 2 1 0; do
            pages=$((bits & 1))
            list=$(((bits >> 1) & 1))
            apps=$(((bits >> 2) & 1))
            echo "Publishing $backend $method pages=$pages text=$list json=$apps"
            token=$(token_for editorial_markdown/save)
            save_publishing "$settings/save" --data-urlencode "ccm_token=$token" -d operation=save -d publishing=1 -d enabled=1 \
                -d "delivery_mode=$method" -d "pages=$pages" -d "text_index=$list" -d "catalog=$apps" \
                -d "verifier=$backend" -d index_path=/llms-index.txt -d alternate=1
            grep -q "value=\"$method\" selected" "$page"
            doc="$origin/second.md"
            index="$origin/llms-index.txt"
            json="$catalog"
            if [[ $method != direct ]] && ((bits)); then
                if [[ $method == incremental ]]; then
                    json="$origin/markdown/pages"
                    concrete task:export-editorial-markdown --incremental
                fi
                if [[ $method == stored ]]; then
                    concrete task:export-editorial-markdown --rebuild
                fi
            fi
            for type in markdown plain json; do
                case $type in
                    markdown) address=$doc; active=$pages ;;
                    plain) address=$index; active=$list ;;
                    json) address=$json; active=$apps ;;
                esac
                status=$(curl -sS -D "$body.headers" -o "$body" -w '%{http_code}' "$address")
                echo "$address $status"
                if ((active)); then
                    test "$status" = 200
                    grep -iq "Content-Type: .*/$type" "$body.headers"
                    grep -q 'Second' "$body"
                    if [[ $type != markdown ]]; then
                        grep -Fq "href=\"$address\"" "$page"
                        if ((pages)); then
                            sed 's|\\/|/|g' "$body" | grep -Fq "$doc"
                        else
                            sed 's|\\/|/|g' "$body" | grep -Fq "$origin/second"
                            if grep -Eq '\.md|"markdown"' "$body"; then exit 1; fi
                        fi
                    fi
                else
                    if ((bits)); then test "$status" = 404; fi
                    if { [[ $status == 200 ]] && grep -iq "Content-Type: .*/$type" "$body.headers"; } || grep -Fq "href=\"$address\"" "$page"; then exit 1; fi
                fi
            done
            if ((!pages)); then
                test "$(curl -sS -o /dev/null -w '%{http_code}' "$origin/second.md")" = 404
                if curl -fsS "$origin/second" | grep -Fq 'type="text/markdown"'; then exit 1; fi
            fi
            if [[ $method == incremental && $bits == 7 ]]; then
                curl -fsS "$json?limit=1" > "$body"
                php -r '
                    $first = json_decode(file_get_contents($argv[1]), true, 16, JSON_THROW_ON_ERROR);
                    if (count($first["results"]) !== 1 || !$first["next_cursor"]) exit(1);
                    echo $first["next_cursor"];
                ' "$body" > "$test_dir/next"
                curl -fsS "$json?limit=1&cursor=$(cat "$test_dir/next")" > "$test_dir/second"
                php -r '
                    $read = fn($file) => json_decode(file_get_contents($file), true, 16, JSON_THROW_ON_ERROR)["results"];
                    $second = $read($argv[2]);
                    if (count($second) !== 1 || $second === $read($argv[1])) exit(1);
                ' "$body" "$test_dir/second"
            fi
            if [[ $bits == 6 ]]; then
                fixture dashboard-deny
                for address in "$index" "$json"; do
                    curl -fsS "$address" -o "$body"
                    grep -q 'Second' "$body"
                    if grep -Fq 'Example' "$body"; then exit 1; fi
                done
                fixture dashboard-grant
            fi
            if [[ $method == direct && $list == 1 ]]; then
                curl -fsS "$index?limit=1" -o "$body"
                grep -Fq 'Next pages' "$body"
                test "$(curl -sS -b "$jar" -o /dev/null -w '%{http_code}' "$index")" = 404
            fi
        done
    done
    fixture dashboard-unlist
    token=$(token_for editorial_markdown/save)
    save_publishing "$settings/save" --data-urlencode "ccm_token=$token" -d operation=save -d publishing=1 -d enabled=1 \
        -d delivery_mode=incremental -d pages=1 -d text_index=1 -d catalog=1 -d "verifier=$backend" -d index_path=/llms-index.txt
}
publishing_matrix
