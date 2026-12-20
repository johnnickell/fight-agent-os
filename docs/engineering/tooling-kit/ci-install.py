"""Render the shared action's independent and linked setup paths."""
from pathlib import Path

from diagrams import Cluster, Diagram, Edge, Node

font = 'DejaVu Sans'
with Diagram('Shared tooling CI: independent and linked setup\nExisting implementation · bbdded6a',
             filename=str(Path(__file__).with_suffix('')), show=False, direction='TB',
             graph_attr={'pad': '0.3', 'fontsize': '18', 'fontname': font, 'splines': 'polyline',
                         'labelloc': 't', 'ranksep': '0.55'},
             node_attr={'shape': 'box', 'style': 'rounded', 'fixedsize': 'false', 'fontsize': '13',
                        'fontname': font, 'labelloc': 'c', 'height': '0.55', 'margin': '0.15,0.1'},
             edge_attr={'fontsize': '11', 'fontname': font, 'style': 'dotted'}):
    caller = Node('Consumer job\nCheck out exact subject; call pinned action', nodeid='caller')
    with Cluster('Agent OS · setup-fight-tooling/action.yml', graph_attr={'fontname': font}):
        route = Node('checkpoint.sh\nIndependent or linked?', nodeid='route')
        save = Node('setup.sh + upload-artifact\nValidate and persist exact selection', nodeid='save')
        find = Node('GitHub Actions API\nFind one original artifact ID', nodeid='find')
        restore = Node('download-artifact\nFetch that exact ID', nodeid='restore')
        hold = Node('Hold linked work\nNever select a replacement', nodeid='hold')
        install = Node('setup.sh\nValidate kit and platform proof\nInstall and discover exact pair', nodeid='install')
    outputs = Node('Consumer receives verified selection, pair,\nidentity and job-local launcher', nodeid='outputs')

    caller >> Edge(label='1. Call') >> route
    route >> Edge(label='2a. Independent: select for this attempt') >> install
    route >> Edge(label='2b. Linked: first attempt') >> save
    route >> Edge(label='2c. Linked: retry') >> find
    save >> Edge(label='3a. After artifact upload') >> install
    find >> Edge(label='3b. Available original') >> restore
    find >> Edge(label='3c. Missing or uncertain') >> hold
    restore >> Edge(label='4a. Validate saved binding') >> install
    restore >> Edge(label='4b. Failed download') >> hold
    install >> Edge(label='5. Verified installation only') >> outputs
    legend = Node('Dotted arrow: runtime step or data handoff\nOther failure paths stop before outputs; see source trace.', nodeid='legend')
    outputs >> Edge(style='invis') >> legend
