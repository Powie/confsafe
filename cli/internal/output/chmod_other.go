//go:build !windows

package output

func isUnsupported(error) bool {
	return false
}
