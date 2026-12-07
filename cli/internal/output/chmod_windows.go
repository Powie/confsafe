package output

// Windows does not support Unix permission bits on open files; ACLs of the
// target directory apply instead.
func isUnsupported(err error) bool {
	return err != nil
}
