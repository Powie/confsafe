// Package placeholder replaces ##NAME## placeholders in config files.
package placeholder

import (
	"regexp"
	"sort"
)

// pattern matches ##NAME## where NAME follows the object naming rules.
var pattern = regexp.MustCompile(`##([A-Za-z0-9_-]{1,64})##`)

// Replace substitutes every ##NAME## with values[NAME]. Unknown placeholders
// stay unchanged and are returned (sorted, without duplicates).
func Replace(content string, values map[string]string) (string, []string) {
	missing := map[string]struct{}{}

	result := pattern.ReplaceAllStringFunc(content, func(match string) string {
		name := match[2 : len(match)-2]
		if value, ok := values[name]; ok {
			return value
		}
		missing[name] = struct{}{}

		return match
	})

	unresolved := make([]string, 0, len(missing))
	for name := range missing {
		unresolved = append(unresolved, name)
	}
	sort.Strings(unresolved)

	return result, unresolved
}
