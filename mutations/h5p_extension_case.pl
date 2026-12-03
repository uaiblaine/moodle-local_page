# h5p_extension_case: compare the extension as typed again, so quiz.H5P is served as a file instead of
# being handed to core's H5P embed page.
s{\\core_text::strtolower\(pathinfo\(\$filename, PATHINFO_EXTENSION\)\) === 'h5p'}{pathinfo(\$filename, PATHINFO_EXTENSION) === 'h5p'};
